<?php
namespace App\Transforms;

abstract class Transforms extends \App\Services\CommonQuery
{
    /**
     * 将Models数据转换到指定格式。<br>
     * user_list 用户端展示列表。<br>
     * user_detail 用户端展示详细。<br>
     * admin_list 管理端展示列表。<br>
     * admin_detail 管理端展示详细。
     */
    public string $action_type = '';
    public function __construct($action_type = 'user_list')
    {
        $this->action_type = $action_type;
    }
    abstract public function transform($item): array;
    abstract public function getExtends($extends): array;
}
