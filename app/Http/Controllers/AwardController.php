<?php
namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AwardController extends Controller
{
    public function index() { return response()->view('award.index')->header('Cache-Control', 'no-store'); }

    public function state(Request $request) { return $this->handle($request, false); }
    public function update(Request $request) { return $this->handle($request, true); }

    private function handle(Request $request, bool $write)
    {
        $host = Auth::guard('admin')->check();
        abort_if($write && !$host, 403, '请先登录管理后台。');
        $file = fopen(storage_path('app/award-state.json'), 'c+');
        abort_if(!$file, 503);
        try {
            abort_unless(flock($file, LOCK_EX), 503);
            $raw = stream_get_contents($file);
            $s = $raw !== '' ? json_decode($raw, true, 512, JSON_THROW_ON_ERROR) : [
                'base'=>range(1, 30), 'prizes'=>[
                    ['name'=>'三等奖','qty'=>3], ['name'=>'二等奖','qty'=>2],
                    ['name'=>'一等奖','qty'=>1], ['name'=>'特等奖','qty'=>1],
                ], 'wins'=>[], 'until'=>0,
            ];
            $now = (int) floor(microtime(true) * 1000);
            if ($write) {
                abort_if($s['until'] > $now, 409, '正在抽奖，请等待揭晓。');
                $action = $request->input('action');
                switch ($action) {
                    case 'draw':
                        $i = $request->validate(['i'=>'required|integer|min:0'])['i'];
                        abort_unless(isset($s['prizes'][$i]), 422, '请选择有效奖项。');
                        $count = count(array_filter($s['wins'], fn ($w) => $w['i'] == $i));
                        abort_if($count >= $s['prizes'][$i]['qty'], 409, '该奖项配额已用完。');
                        $available = array_values(array_diff($s['base'], array_column($s['wins'], 'n')));
                        abort_if(!$available, 409, '奖池已抽空。');
                        $s['wins'][] = ['i'=>(int)$i, 'n'=>$available[random_int(0, count($available)-1)]];
                        $s['until'] = $now + 3000;
                        break;
                    case 'reset':
                        $s['wins'] = [];
                        $s['until'] = 0;
                        break;
                    case 'settings':
                        abort_if($s['wins'], 409, '请先重新开始，再修改设置。');
                        $data = $request->validate([
                            'base'=>'required|array|min:1|max:1000', 'base.*'=>'required|integer|min:1|max:2147483647|distinct',
                            'prizes'=>'required|array|min:1|max:30', 'prizes.*.name'=>'required|string|max:40',
                            'prizes.*.qty'=>'required|integer|min:1|max:1000',
                        ]);
                        abort_if(array_sum(array_column($data['prizes'], 'qty')) > count($data['base']), 422, '奖项总配额不能超过号码数。');
                        $s['base'] = array_values(array_map('intval', $data['base']));
                        $s['prizes'] = array_values($data['prizes']);
                        break;
                    default: abort(422, '无效操作。');
                }
                $encoded = json_encode($s, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
                rewind($file);
                abort_unless(fwrite($file, $encoded) === strlen($encoded) && ftruncate($file, strlen($encoded)) && fflush($file), 503);
            }
            $s['ms'] = max(0, $s['until'] - $now);
            if ($s['ms']) array_pop($s['wins']);
            $s['host'] = $host;
            return response()->json($s)->header('Cache-Control', 'no-store');
        } finally {
            fclose($file);
        }
    }
}
