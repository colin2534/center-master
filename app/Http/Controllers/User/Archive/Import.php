<?php

namespace App\Http\Controllers\User\Archive;

use App\Jobs\ArchiveImportAnps;
use App\Jobs\ArchiveImportASCP;
use App\Models\Archive;
use App\Models\ArchiveData;
use App\Models\Misaka\TestCard;
use App\Models\TestServer\DataReport55;
use App\Models\TestServer\DataReport6;
use App\Models\TestServer\DataReport9;
use App\Models\TestServer\DataReport18;
use App\Models\TestServer\DataReport27;
use App\Models\TestServer\Report;
use App\Models\TestServer\Test;
use App\Services\Archive\Transforms\Report55;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class Import extends Controller
{
    /**
     * 导入青少年学习潜能测评报告数据
     */
    public function anps(Request $request, Archive $archive): JsonResponse
    {
        $user = $request->user('web');
        if ($archive->user_id != $user->id) {
            return $this->Error('档案不存在');
        }
        $data = $request->json()->all();
        if (empty($data['tcid'])) {
            return $this->Error('请填写测评卡号');
        }
        if (empty($data['tcpw'])) {
            return $this->Error('请填写测评卡密码');
        }

        // 查询卡信息
        $card = TestCard::find($data['tcid']);
        if (! $card || $card->password != $data['tcpw']) {
            return $this->Error('测评卡密错误');
        }
        if (! $card->api_report_id || ! $card->report_io) {
            return $this->Error('测评卡未出报告');
        }
        // 读取报告数据
        $test = Test::find($card->api_test_id);
        if (! $test) {
            return $this->Error('未查询到测评数据');
        }
        // 读取报告信息
        $report = Report::find($card->api_report_id);
        if (! $report) {
            return $this->Error('未查询到报告数据');
        }
        if ($report->report != 55) {
            return $this->Error('该测评卡不支持');
        }
        // 读取数据
        $report_data = DataReport55::find($report->report_id);
        if (! $report_data) {
            return $this->Error('读取报告失败');
        }
        // 构建数据
        $rp_data = [
            'user' => [
                'name' => $test->name,
                'gender' => $test->gender,
                'age' => $test->age,
                'edu' => $test->edu,
                'test_start' => $test->create_time,
                'test_complete' => $test->complete_time,
            ],
            'view_score' => json_decode($report_data->data, true),
        ];
        $md = Report55::main($rp_data);
        // 将其他的标记为已过期
        ArchiveData::where('archive_id', $archive->id)->where('type', 2)->update(['expired' => true]);
        // 保存
        $adata = new ArchiveData;
        $adata->archive_id = $archive->id;
        $adata->type = ArchiveData::TYPE_Report_ANPS;
        $adata->name = $card->tcid.' 青少年学习潜能测评报告';
        $adata->text = $md;
        $adata->save();
        // 异步解读
        ArchiveImportAnps::dispatch($adata->id);

        // 输出
        return $this->Success([
            'archive_data_id' => $adata->id,
        ]);
    }

    public function ascp(Request $request, Archive $archive): JsonResponse
    {
        $user = $request->user('web');
        if ($archive->user_id != $user->id) {
            return $this->Error('档案不存在');
        }
        $data = $request->json()->all();
        if (empty($data['tcid'])) {
            return $this->Error('请填写测评卡号');
        }
        if (empty($data['tcpw'])) {
            return $this->Error('请填写测评卡密码');
        }

        // 查询卡信息
        $card = TestCard::find($data['tcid']);
        if (! $card || $card->password != $data['tcpw']) {
            return $this->Error('测评卡密错误');
        }
        if (! $card->api_report_id || ! $card->report_io) {
            return $this->Error('测评卡未出报告');
        }
        // 读取报告数据
        $test = Test::find($card->api_test_id);
        if (! $test) {
            return $this->Error('未查询到测评数据');
        }
        // 读取报告信息
        $report = Report::find($card->api_report_id);
        if (! $report) {
            return $this->Error('未查询到报告数据');
        }
        // 读取数据
        if ($report->report == 6) {
            $report_data = DataReport6::find($report->report_id);
        } else if ($report->report == 9) {
            $report_data = DataReport9::find($report->report_id);
        } else if ($report->report == 18) {
            $report_data = DataReport18::find($report->report_id);
        } else if ($report->report == 27) {
            $report_data = DataReport27::find($report->report_id);
        } else {
            return $this->Error('该测评卡不支持');
        }
        if (! $report_data) {
            return $this->Error('读取报告失败');
        }
        // 构建数据
        $md = "# ASCP（青少年生涯发展综合素质测评）Assessment of Potential Occupational Compatency for the adolescent

## MMPI 指标得分
| 指标 | 得分 |
|-----|-----|
| L | {$report_data->L} |
| K | {$report_data->K} |
| Hs | {$report_data->Hs} |
| D | {$report_data->D} |
| Hy | {$report_data->Hy} |
| Pd | {$report_data->Pd} |
| Pa | {$report_data->Pa} |
| Pt | {$report_data->Pt} |
| Sc | {$report_data->Sc} |
| Ma | {$report_data->Ma} |
| Si | {$report_data->Si} |

## CSQ
| 名称 | 指标 | 得分 |
|-------|-----|-----|
| 归因模式 | C1 | {$report_data->C1} |
| 求助动机 | C2 | {$report_data->C2} |
| 现实性 | C3 | {$report_data->C3} |
| 坚韧性 | C4 | {$report_data->C4} |
| 合理化 | C5 | {$report_data->C5} |
| 行动力 | C6 | {$report_data->C6} |
";
        $md .= "### 1. 归因模式
 - **自责**: {$report_data->C1}%
 - **归咎其它**: ".(100 - $report_data->C1)."%
 - **指标解析**: ";
        if ($report_data->C1 < 51.9) $md .= "`归咎其它` 遇到问题时，您比".(100 - $report_data->C1)."%的同质人群更善于从外部发现原因。这种归因的机制，有利于用更开阔的视野去寻找问题的原因，同时，心理学研究表明，遇事不顺时，适当外归因能缓解压力。不过，如果遇到问题经常归咎于他人或外在的环境条件，会给人一种爱找借口或推卸责任的印象，所以有则加勉无则改之。\n";
        else $md .= "`自责` 遇到困难时，您比{$report_data->C1}%同质人群更倾向于在自己身上找原因，认为是自己的责任或自己的能力尚不足, 这是一种内省精神的体现，研究表明，遇到愉快或成功的事，进行内归因能增强自信，有利于心理健康；遇事不顺时，进行内归因能不断内省、增强动力、努力奋斗，不过要注意，也不是所有的问题一定都来自于您自己，如果对自己要求过高，会容易产生心理压力的和影响心理健康。\n";

        $md .= "### 2. 求助动机
 - **求助**: {$report_data->C2}%
 - **独立解决**: ".(100 - $report_data->C2)."%
 - **指标解析**: ";
        if ($report_data->C2 < 56.2) $md .= "`独立解决` 遇到困难或问题，".(100 - $report_data->C2)."%的同质人群比您的求助动机和主动求助的行为要强。您常倾向于自己寻找解决困难或问题的方法，自我认同感高，相信自己的能力能够解决目前的困难或问题。喜欢独立解决问题非常好，但如果在自力更生为基础的同时，也能借助他人的帮助和力量，你可能会取得更好的成绩。\n";
        else $md .= "`求助` 遇到困难或问题时，您比{$report_data->C2}%的同质人群更倾向于主动求助他人。在面临困难或问题的时候，您能够并且常倾向于寻求外部的帮助或援助。我们的研究发现，善于寻求外部帮助的人，团队意识与合作精神不错，而且心理健康水平也比较高。但要注意的是，如果求助过头了，可能会影响自己独立能力的构建和发展。\n";

        $md .= "### 3. 现实性
 - **幻想**: {$report_data->C3}%
 - **现实型**: ".(100 - $report_data->C3)."%
 - **指标解析**: ";
        if ($report_data->C3 < 50) $md .= "`现实型` 遇到问题时，您比".(100 - $report_data->C3)."%的同质人群更加着眼于现实，没有太多不切实际的幻想。在遇事时，更多的是立即寻找解决难题的方法，而不是靠幻想来寻求自我安慰和逃避现实。\n";
        else $md .= "`幻想` 遇到困难或问题时，您比{$report_data->C3}%的同质人群更容易用幻想来寻找自我安慰，而不是直面现实以寻找突破。幻想是想象的一个更高的层次，是一种合理的想象，更是一种创造性思维的迸发。当然，从幻想中寻找灵感有助于创造性地解决问题，但幻想本身并没有解决问题，所以要注意当不切实际的幻想太多的时候，要适当理性一点，回到现实并尝试用行动解决实际问题。\n";

        $md .= "### 4. 坚韧性
 - **退避**: {$report_data->C4}%
 - **直面难题（坚韧型）**: ".(100 - $report_data->C4)."%
 - **指标解析**: ";
        if ($report_data->C4 < 50) $md .= "`直面难题（坚韧型）` 遇到困难或挫折时，您比".(100 - $report_data->C3)."%的同质人群能够更勇敢地面对现实。勇敢您的心理能量，这个能量通过努力表现在行为上。能够直面困难和问题，也说明内心比较强大，并且能较好地适应社会角色的变化。\n";
        else $md .= "`退避` 遇到困难时，您比{$report_data->C4}%的同质人群更倾向于选择放弃或退避。遇到自己解决不了的问题或者困难时，许多青少年学生会产生一定的退避反应，但您的退避心理反应和退避行为表现偏高了一点。\n";

        $md .= "### 5. 合理化
 - **合理化**: {$report_data->C5}%
 - **压力积累（压迫型）**: ".(100 - $report_data->C5)."%
 - **指标解析**: ";
        if ($report_data->C5 < 50) $md .= "`压力积累（压迫型）` 在面对困难或问题时，您比".(100 - $report_data->C5)."%的同质人群更容易积累压力，并压迫自己去完成。每个人或多或少都有一些生活压力，有些人会自我减压，适当放松自己。您在面临较多压力时，更多的是压迫自己去努力、去奋斗，一定程度的压力确实可以激发自己的潜力，但您有时会过多地压迫自己，形成心理负担，这样容易造成烦躁和疲惫等。\n";
        else $md .= "`合理化` 在面对困难或问题时，您比{$report_data->C5}%的同质人群更会自我减压，更善于把自己的困境看成很自然的事情，认为事情总会得到解决或者自己有能力解决，从而积极面对，度过难关。适当的合理化，能让自己以一种轻松的心态解决问题，但过度的合理化，很容易轻浮，做事没有动力，容易散失人生目标。\n";

        $md .= "### 6. 行动力
 - **解决问题**: {$report_data->C6}%
 - **拖延**: ".(100 - $report_data->C6)."%
 - **指标解析**: ";
        if ($report_data->C6 < 50) $md .= "在面对困难或问题时，您比".(100 - $report_data->C6)."%的同质人群更容易做事拖拉，没有很强的行动力。习惯于做事总往后拖延一步，总愿意在行动之前先要让自己享受一下最后的安逸。只是在休息之后又想继续享受，这样直到期限快满时才来开始行动。事实就是，拖延很容易导致行动的失败和做事没有效率，所以，您还是需要尽量克服，增强自己的行动力。\n";
        else $md .= "在面对困难或问题时，您比{$report_data->C6}%的同质人群更擅于马上行动，立即寻找解决方案。在制定好计划以后就是立即行动。立即行动，使你保持较高的热情和斗志，有很高的办事效率。成功者必是立即行动者。只有立即行动才能挤出比别人更多的时间，比别人提前抓住机遇。\n";

        // 将其他的标记为已过期
        ArchiveData::where('archive_id', $archive->id)->where('type', ArchiveData::TYPE_Report_ASCP)->update(['expired' => true]);
        // 保存
        $adata = new ArchiveData;
        $adata->archive_id = $archive->id;
        $adata->type = ArchiveData::TYPE_Report_ASCP;
        $adata->name = $card->tcid.' 青少年生涯发展综合素质测评';
        $adata->text = $md;
        $adata->save();
        // 异步解读
        ArchiveImportASCP::dispatch($adata->id);

        // 输出
        return $this->Success([
            'archive_data_id' => $adata->id,
        ]);
    }

}
