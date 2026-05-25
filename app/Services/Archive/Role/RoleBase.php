<?php

namespace App\Services\Archive\Role;

use App\Models\Archive;
use App\Models\ArchiveAnalyze;
use App\Models\ArchiveMessage;

/**
 * AI角色基类
 */
abstract class RoleBase
{
    /**
     * 创建新的对话后会触发此事件，在此处填充角色的系统提示词，基础数据等
     * @param array{
     *     role: string, // 消息类型：system=系统提示词 user=用户发送的消息 assistant=ai回复内容
     *     content: string, // 消息内容文本
     *     hide: bool, // 向前端输出时，是否隐藏本条消息
     * } $msg 消息内容
     */
    abstract public static function StartNewMessage(array &$msg, ArchiveMessage $message, Archive $archive, ?ArchiveAnalyze $analyze = null): void;
}
