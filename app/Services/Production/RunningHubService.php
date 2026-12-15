<?php
namespace App\Services\Production;

use App\Models\AiApiIntegration;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Symfony\Component\Process\Process;

class RunningHubService
{
    public const WORKFLOW = '2113074839685779458';
    public const LONGCAT_WORKFLOW = '2132401840087195650';
    public function integration(): AiApiIntegration {
        $p=AiApiIntegration::requireDefault('avatar'); $url=parse_url($p->base_url);
        if (($url['scheme']??'')!=='https' || isset($url['user']) || isset($url['port']) || !in_array(strtolower($url['host']??''), ['www.runninghub.cn','www.runninghub.ai'], true) || $p->model!==self::WORKFLOW)
            throw new RuntimeException('请检查 RunningHub 官方地址和数字人工作流配置。');
        return $p;
    }
    private function url(AiApiIntegration $p, string $path): string { return 'https://'.parse_url($p->base_url,PHP_URL_HOST).$path; }
    private function json(AiApiIntegration $p, string $path, array $data): array {
        $r=Http::withToken($p->api_key)->acceptJson()->timeout(120)->withoutRedirecting()->post($this->url($p,$path),$data);
        if (!$r->successful()) throw new RuntimeException('RunningHub 请求失败，请检查服务商任务记录。');
        return $r->json() ?: [];
    }
    public function upload(AiApiIntegration $p, string $bytes, string $name, string $mime): string {
        $r=Http::timeout(90)->withoutRedirecting()->attach('file',$bytes,$name,['Content-Type'=>$mime])
            ->post($this->url($p,'/task/openapi/upload'),['apiKey'=>$p->api_key,'fileType'=>'input']);
        $body=$r->json();
        if (!$r->successful() || (isset($body['code']) && !in_array((string)$body['code'],['0','200'],true)) || !data_get($body,'data.fileName')) throw new RuntimeException('RunningHub 素材上传失败，请检查服务商记录。');
        return (string) $body['data']['fileName'];
    }
    public function create(AiApiIntegration $p, string $image, string $audio, string $ratio, float $seconds, string $engine = 'infinitetalk'): array {
        if ($seconds<=0 || $seconds>60) throw new RuntimeException('配音超过 60 秒或无法读取时长，未提交数字人生成。');
        $portrait=$ratio==='portrait';
        $nodes=[['284','image',$image],['125','audio',$audio],['245','value',$portrait?'480':'832'],['246','value',$portrait?'832':'480'],['270','value',(string)(ceil($seconds*25)+25)]];
        if ($engine === 'longcat') $nodes=[['1','image',$image],['2','audio',$audio],['33','value','480']];
        $payload=['apiKey'=>$p->api_key,'workflowId'=>$engine === 'longcat' ? self::LONGCAT_WORKFLOW : self::WORKFLOW,'nodeInfoList'=>array_map(fn($x)=>['nodeId'=>$x[0],'fieldName'=>$x[1],'fieldValue'=>$x[2]],$nodes)];
        if ($engine === 'longcat') $payload['instanceType']='plus';
        return $this->json($p,'/task/openapi/create',$payload);
    }
    public function output(AiApiIntegration $p, string $taskId): ?string {
        $body=$this->json($p,'/task/openapi/outputs',['apiKey'=>$p->api_key,'taskId'=>$taskId]);
        if (in_array((int)($body['code']??-1),[804,813],true)) return null;
        if ((string)($body['code']??'')!=='0') throw new RuntimeException('视频任务查询失败，请凭任务 ID 检查服务商记录。');
        foreach (($body['data']??[]) as $row) if (($row['fileType']??'')==='video' || preg_match('/\.mp4(?:\?|$)/i',$row['fileUrl']??'')) return (string) $row['fileUrl'];
        throw new RuntimeException('视频任务已结束，但未返回视频文件。');
    }
    public function download(string $url): string {
        $u=parse_url($url); $host=strtolower($u['host']??'');
        $allowed=false; foreach (['aliyuncs.com','runninghub.cn','runninghub.ai','xiaoyaoyou.com','volces.com'] as $suffix) if ($host===$suffix || str_ends_with($host,'.'.$suffix)) $allowed=true;
        if (($u['scheme']??'')!=='https' || isset($u['user']) || isset($u['port']) || !$allowed) throw new RuntimeException('视频结果地址不在服务商域名范围内。');
        $r=Http::timeout(90)->withoutRedirecting()->withOptions(['stream'=>true])->get($url);
        if (!$r->successful() || (int)$r->header('Content-Length')>100*1024*1024) throw new RuntimeException('视频下载失败或超过大小限制。');
        $in=$r->toPsrResponse()->getBody(); $out=tempnam(sys_get_temp_dir(),'ndjy-video-'); $fp=fopen($out,'wb'); $size=0;
        try { while (!$in->eof()) { $chunk=$in->read(65536); $size+=strlen($chunk); if ($size>100*1024*1024) throw new RuntimeException('视频文件超过大小上限。'); fwrite($fp,$chunk); } }
        catch (\Throwable $e) { fclose($fp); @unlink($out); throw $e; }
        fclose($fp); $header=file_get_contents($out,false,null,0,12);
        if (substr($header,4,4)!=='ftyp') { @unlink($out); throw new RuntimeException('服务未返回有效 MP4 视频。'); }
        if (substr($header,8,4)==='qt  ') {
            $converted=$out.'.mp4'; $proc=new Process(['ffmpeg','-nostdin','-y','-i',$out,'-map','0:v:0','-map','0:a?','-c','copy','-movflags','+faststart','-f','mp4',$converted]); $proc->setTimeout(60); $proc->run(); @unlink($out);
            if (!$proc->isSuccessful()) { @unlink($converted); throw new RuntimeException('视频封装转换失败，可重新查询结果，无需重新生成。'); }
            return $converted;
        }
        return $out;
    }
    public function duration(string $wav): float {
        $rate=0; $size=0; $total=strlen($wav);
        for ($i=12;$i+8<=$total;) { $name=substr($wav,$i,4); $len=unpack('V',substr($wav,$i+4,4))[1]; if ($i+8+$len>$total) break;
            if ($name==='fmt ' && $len>=16) $rate=unpack('V',substr($wav,$i+16,4))[1]; if ($name==='data') $size+=$len; $i+=8+$len+($len%2); }
        if (!$rate || !$size) throw new RuntimeException('无法读取配音时长，未提交数字人生成。'); return $size/$rate;
    }
}
