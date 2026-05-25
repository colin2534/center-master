<?php

namespace App\Http\Controllers;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Foundation\Validation\ValidatesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller as BaseController;

class Controller extends BaseController
{
    use AuthorizesRequests, ValidatesRequests;

    const ResponseStatus_FAIL = 'fail';

    const ResponseStatus_SUCCESS = 'success';

    const ResponseStatus_NEEDLOGIN = 'need_login';

    const ResponseStatus_NEEDLOGIN_WEIXIN_MP_BASE = 'need_login.mp_weixin_base';

    /** @var string 服务未开通，一般用于付费课程、会员功能 */
    const ResponseStatus_Service_not_activated = 'Service not activated';

    /** @var string 未授权访问 */
    const ResponseStatus_Unauthorized_Access = 'Unauthorized access';

    /**
     * 向前端输出json数据
     *
     * @param  string  $status  本次请求的状态：可选值：success，fail，need_login
     * @param  string  $message  状态信息
     * @param  mixed  $data  数据
     */
    public static function JsonResponse(string $status, string $message, mixed $data = '', int $http_status = 200): JsonResponse
    {
        return new JsonResponse([
            'status' => $status,
            'message' => $message,
            'data' => $data,
        ], $http_status, [
            'Content-Type' => 'application/json',
        ]);
    }

    /**
     * JsonResponse的快捷调用封装
     * 向前端返回本次请求失败
     *
     * @param  string  $message  错误信息
     * @return JsonResponse
     */
    public function Error($message)
    {
        return self::JsonResponse(self::ResponseStatus_FAIL, $message);
    }

    /**
     * JsonResponse的快捷调用封装
     * 向前端返回本次请求成功
     *
     * @param  mixed  $data  响应数据
     * @param  string  $message  额外响应信息
     * @return JsonResponse
     */
    public function Success($data, $message = '')
    {
        return self::JsonResponse(self::ResponseStatus_SUCCESS, $message, $data);
    }

    /**
     * JsonResponse的快捷调用封装
     * 向前端返回要求登录
     *
     * @return JsonResponse
     */
    public function NeedLogin()
    {
        return self::JsonResponse(Controller::ResponseStatus_NEEDLOGIN, 'Please login to your account');
    }

    /**
     * Models分页查询、数据转换工具
     * 用于将查询结果转换成前端需要的格式
     * @param LengthAwarePaginator $paginator
     * @param callable|object|string $transformer 数据转换回调参数，将model转换到前端所需数据
     * @param array|null $extends 扩展数据，例如：订单状态列表，支付类型列表
     * @return JsonResponse
     */
    public function transform(LengthAwarePaginator $paginator, callable|object|string $transformer, ?array $extends = null): JsonResponse
    {
        $data = $this->runTransformer($paginator->items(), $transformer);
        $pagination = [
            'count' => count($data), // 本页数量
            'current_page' => $paginator->currentPage(), // 当前页码
            'per_page' => $paginator->perPage(), // 每页数量
            'total' => $paginator->total(), // 总计数量
            'total_pages' => $paginator->lastPage(), // 总页数
        ];
        if (is_array($transformer) && is_object($transformer[0]) && method_exists($transformer[0], 'getExtends')) {
            $extends = call_user_func([$transformer[0], 'getExtends'], $extends);
        }

        return $this->Success([
            'list' => $data,
            'meta' => [
                'pagination' => $pagination,
            ],
            'extends' => $extends,
        ]);
    }

    private function runTransformer(array $source, callable|object|string $transformer): array
    {
        $result = [];
        foreach ($source as $item) {
            $result[] = call_user_func($transformer, $item);
        }

        return $result;
    }
}
