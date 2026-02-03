<?php

namespace app\common\library;

use app\admin\model\Admin;

/**
 * 管理员辅助类
 * 用于统一获取管理员信息
 */
class AdminHelper
{
    /**
     * 默认管理员ID
     */
    const DEFAULT_ADMIN_ID = 1;

    /**
     * 获取管理员信息
     * 
     * @param int $adminId 管理员ID，默认为1
     * @param string $groupId 群组ID，用于构建完整的发送者信息
     * @return array 管理员信息数组，包含 id, username, nickname, avatar, name, type, member_id, group_id
     */
    public static function getAdminInfo(int $adminId = self::DEFAULT_ADMIN_ID, string $groupId = '22'): array
    {
        try {
            // 从数据库查询管理员信息（使用admin表，不是user表）
            $admin = Admin::find($adminId);
            
            if (!$admin) {
                // 如果找不到管理员，返回默认信息
                return [
                    'id' => $adminId,
                    'username' => 'admin',
                    'nickname' => '系统管理员',
                    'avatar' => '',
                    'name' => '系统管理员',
                    'type' => 'admin',
                    'member_id' => $adminId,
                    'group_id' => $groupId,
                ];
            }
            
            // 获取管理员数据
            $adminData = $admin->toArray();
            
            // 获取头像（Admin模型可能有访问器，需要检查）
            $avatar = $admin->avatar ?? '';
            // 如果头像不是完整URL，需要格式化
            if ($avatar && !preg_match('/^https?:\/\//', $avatar)) {
                // 使用 full_url 函数格式化头像URL
                if (function_exists('full_url')) {
                    $avatar = full_url($avatar, false);
                }
            }
            
            // 构建完整的发送者信息
            return [
                'id' => $adminData['id'] ?? $adminId,
                'username' => $adminData['username'] ?? 'admin',
                'nickname' => $adminData['nickname'] ?? $adminData['username'] ?? '系统管理员',
                'avatar' => $avatar,
                'name' => $adminData['nickname'] ?? $adminData['username'] ?? '系统管理员',
                'type' => 'admin',
                'member_id' => $adminData['id'] ?? $adminId,
                'group_id' => $groupId,
            ];
        } catch (\Exception $e) {
            // 如果查询失败，返回默认信息
            \think\facade\Log::error('获取管理员信息失败：' . $e->getMessage());
            return [
                'id' => $adminId,
                'username' => 'admin',
                'nickname' => '系统管理员',
                'avatar' => '',
                'name' => '系统管理员',
                'type' => 'admin',
                'member_id' => $adminId,
                'group_id' => $groupId,
            ];
        }
    }
}

