<?php

namespace App\Console\Commands;

use App\Models\Order;
use App\Services\OrderAction;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class orderAutoClose extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'app:order-auto-close';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '关闭过期订单';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $page_size = 200;
        while (true) {
            $count = DB::transaction(function () use ($page_size) {
                $query = Order::query()
                    ->where('status', Order::status_WAIT_BUYER_PAY)
                    ->whereNotNull('expired_at')
                    ->where('expired_at', '<', Carbon::now())
                    ->forPage(1, $page_size)
                    ->lockForUpdate()
                    ->get();
                echo '关闭订单总数：', $query->count(), ' ...';

                foreach ($query as $order) {
                    try {
                        OrderAction::toClose($order);
                    } catch (\Exception  $e) {
                        Log::channel('error')->error(self::class.' '.$e->getMessage()."\r\n".$e->getTraceAsString());
                    }
                }

                return $query->count();
            });
            echo PHP_EOL;
            if ($count < $page_size) {
                break;
            }
        }

    }
}
