<?php
namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Jobs\RunProductionAvatar;
use App\Models\ProductionAvatarTask;
use App\Models\ProductionVoice;
use App\Services\Production\BailianVoiceService;
use App\Services\Production\RunningHubService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

class ProductionAvatarController extends Controller
{
    public function index(Request $r) { return $this->Success(['items'=>ProductionAvatarTask::where('user_id',$r->user()->id)->where('engine', $r->route('engine') ?? 'infinitetalk')->latest()->limit(50)->get()]); }
    public function store(Request $r, BailianVoiceService $speech, RunningHubService $hub) {
        if (!in_array((string) $r->user()->id, config('production_media.allowed_user_ids', []), true)) return response()->json(['status'=>'fail','message'=>'数字人生成功能暂未向此账号开放。'], 403);
        $d=$r->validate(['voice_id'=>'required|integer','text'=>'required|string|max:600','rate'=>'nullable|numeric|min:0.5|max:2',
            'volume'=>'nullable|integer|min:0|max:100','instruction'=>'nullable|string|max:100','ratio'=>'required|in:portrait,landscape',
            'request_key'=>['required','string','min:16','max:80','regex:/^[a-zA-Z0-9-]+$/'],'image'=>'required|file|mimes:jpg,jpeg,png,webp|max:10240']);
        $existing=ProductionAvatarTask::where('user_id',$r->user()->id)->where('request_key',$d['request_key'])->first();
        if ($existing) return $this->Success($existing);
        $voice=ProductionVoice::where('user_id',$r->user()->id)->where('active',true)->findOrFail($d['voice_id']);
        try {
            $provider=$speech->integration(); $hub->integration();
            if ($voice->workspace_host!==strtolower((string)parse_url($provider->base_url,PHP_URL_HOST))) throw new RuntimeException('音色与当前百炼业务空间不一致。');
            if (!function_exists('imagecreatefromstring')) throw new RuntimeException('图片处理组件尚未启用。');
            $file=$r->file('image'); $size=@getimagesize($file->getRealPath());
            if (!$size || $size[0]*$size[1]>20000000) throw new RuntimeException('图片无效或像素超过 2000 万，请调整后重试。');
            $im=@imagecreatefromstring(file_get_contents($file->getRealPath())); if (!$im) throw new RuntimeException('无法读取图片，请更换图片。');
            if (($size['mime']??'')==='image/jpeg' && function_exists('exif_read_data')) {
                $exif=@exif_read_data($file->getRealPath()); $angle=[3=>180,6=>-90,8=>90][$exif['Orientation']??1]??0;
                if ($angle) { $rotated=imagerotate($im,$angle,0); if ($rotated) { imagedestroy($im); $im=$rotated; } }
            }
            $width=$d['ratio']==='portrait'?480:832; $height=$d['ratio']==='portrait'?832:480;
            $scale=max($width/imagesx($im),$height/imagesy($im)); $sw=$width/$scale; $sh=$height/$scale;
            $out=imagecreatetruecolor($width,$height); imagecopyresampled($out,$im,0,0,(int)((imagesx($im)-$sw)/2),(int)((imagesy($im)-$sh)/2),$width,$height,(int)$sw,(int)$sh);
            ob_start(); imagejpeg($out,null,92); $jpeg=ob_get_clean(); imagedestroy($im); imagedestroy($out);
            $path='production/'.$r->user()->id.'/'.Str::uuid().'.jpg';
            if (!Storage::disk('local')->put($path,$jpeg)) throw new RuntimeException('图片保存失败。');
            $task=ProductionAvatarTask::firstOrCreate(['user_id'=>$r->user()->id,'request_key'=>$d['request_key']],['voice_id'=>$voice->id,'text'=>$d['text'],
                'engine'=>$r->route('engine') ?? 'infinitetalk','rate'=>$d['rate']??1,'volume'=>$d['volume']??50,'instruction'=>$d['instruction']??null,'ratio'=>$d['ratio'],'image_path'=>$path,'status'=>'queued']);
            if (!$task->wasRecentlyCreated) Storage::disk('local')->delete($path);
            else { try { RunProductionAvatar::dispatch($task->id); } catch (\Throwable) { $task->update(['status'=>'failed','error'=>'任务入队失败，未调用生成服务。']); } }
            return $this->Success($task->fresh(),'任务已提交');
        } catch (RuntimeException $e) { return response()->json(['status'=>'fail','message'=>$e->getMessage()],422); }
    }
    public function refresh(Request $r, int $id) {
        $task=ProductionAvatarTask::where('user_id',$r->user()->id)->findOrFail($id);
        if ($task->status!=='failed' || !$task->external_task_id) return response()->json(['status'=>'fail','message'=>'此任务没有可重新查询的视频结果。'],422);
        if (ProductionAvatarTask::whereKey($id)->where('status','failed')->update(['status'=>'video','polls'=>0,'error'=>null])) {
            try { RunProductionAvatar::dispatch($id); } catch (\Throwable) { $task->update(['status'=>'failed','error'=>'查询入队失败，可再次查询。']); }
        }
        return $this->Success($task->fresh());
    }
    public function video(Request $r,int $id) {
        $task=ProductionAvatarTask::where('user_id',$r->user()->id)->findOrFail($id);
        abort_unless($task->video_path && Storage::disk('local')->exists($task->video_path),404);
        return Storage::disk('local')->response($task->video_path,null,['Content-Type'=>'video/mp4','Cache-Control'=>'private, no-store']);
    }
    public function audio(Request $r,int $id) {
        $task=ProductionAvatarTask::where('user_id',$r->user()->id)->findOrFail($id);
        abort_unless($task->audio_path && Storage::disk('local')->exists($task->audio_path),404);
        return Storage::disk('local')->response($task->audio_path,null,['Content-Type'=>'audio/wav','Cache-Control'=>'private, no-store']);
    }
}
