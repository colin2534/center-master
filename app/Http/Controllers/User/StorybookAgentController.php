<?php
namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class StorybookAgentController extends Controller
{
    public function draft(Request $request)
    {
        $dir = Storage::disk('local')->path('storybook-agent');
        if (!is_dir($dir)) mkdir($dir, 0755, true);
        $file = fopen($dir.'/'.(int)$request->user()->id.'.json', 'c+');
        abort_unless($file && flock($file, LOCK_EX), 500, '草稿暂时无法保存');
        try {
            $current = json_decode(stream_get_contents($file), true) ?: ['revision'=>0, 'draft'=>null];
            if ($request->isMethod('put')) {
                $data = $request->validate(['revision'=>'required|integer|min:0','draft'=>'required|array']);
                abort_if(strlen(json_encode($data['draft'])) > 1000000, 422, '草稿过大');
                abort_if($current['revision'] !== $data['revision'], 409, '另一窗口已保存，请先导出当前草稿再刷新');
                $current = ['revision'=>$current['revision']+1,'draft'=>$data['draft']];
                rewind($file); ftruncate($file,0); fwrite($file,json_encode($current,JSON_UNESCAPED_UNICODE)); fflush($file);
            }
            return $this->Success($current);
        } finally { flock($file, LOCK_UN); fclose($file); }
    }
}
