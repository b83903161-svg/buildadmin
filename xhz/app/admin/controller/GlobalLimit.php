<?php

namespace app\admin\controller;

use think\facade\Db;
use app\common\controller\Backend;

/**
 * 全局限额配置管理
 */
class GlobalLimit extends Backend
{
    /**
     * 获取全局限额配置
     */
    public function index(): void
    {
        try {
            // 从数据库配置表读取
            $limits = Db::name('config')
                ->where('group', 'global_limits')
                ->select()
                ->toArray();
            
            $limitsData = [];
            
            if (empty($limits)) {
                // 如果数据库没有配置，返回默认值
                $limitsData = [
                    ['key' => 'six_tm', 'name' => '特码', 'single' => 0, 'period' => 0],
                    ['key' => 'six_liangmian', 'name' => '两面', 'single' => 0, 'period' => 0],
                    ['key' => 'six_bose', 'name' => '波色', 'single' => 0, 'period' => 0],
                    ['key' => 'six_texiao', 'name' => '特肖', 'single' => 0, 'period' => 0],
                    ['key' => 'six_liuxiao', 'name' => '六肖', 'single' => 0, 'period' => 0],
                ];
            } else {
                // 将配置转换为易读格式
                foreach ($limits as $limit) {
                    $value = json_decode($limit['value'], true) ?? [];
                    $limitsData[] = [
                        'id' => $limit['id'] ?? 0,
                        'key' => $limit['name'] ?? '',
                        'name' => $this->getGameName($limit['name'] ?? ''),
                        'single' => isset($value['single']) ? floatval($value['single']) : 0,
                        'period' => isset($value['period']) ? floatval($value['period']) : 0,
                    ];
                }
            }
            
            $this->success('获取成功', [
                'limits' => $limitsData,
                'remark' => '单注限额：单次投注最大金额；每期限额：单期所有用户投注总额上限（0表示不限制）',
            ]);
        } catch (\Exception $e) {
            \think\facade\Log::error('全局限额获取失败：' . $e->getMessage());
            $this->error('获取配置失败：' . $e->getMessage());
        }
    }

    /**
     * 保存全局限额配置
     */
    public function save(): void
    {
        try {
            $data = $this->request->post();
            if (!isset($data['limits']) || !is_array($data['limits'])) {
                $this->error('参数错误：limits必须是数组');
                return;
            }

            Db::startTrans();
            
            $limitKeys = ['six_tm', 'six_liangmian', 'six_bose', 'six_texiao', 'six_liuxiao'];
            $limitNames = ['特码', '两面', '波色', '特肖', '六肖'];
            
            foreach ($limitKeys as $index => $key) {
                $limitItem = null;
                foreach ($data['limits'] as $item) {
                    if (isset($item['key']) && ($item['key'] === $key || $item['key'] === $limitNames[$index])) {
                        $limitItem = $item;
                        break;
                    }
                }
                
                if (!$limitItem) {
                    continue;
                }
                
                $single = isset($limitItem['single']) ? floatval($limitItem['single']) : 0;
                $period = isset($limitItem['period']) ? floatval($limitItem['period']) : 0;
                
                // 确保值为正数
                if ($single < 0) $single = 0;
                if ($period < 0) $period = 0;
                
                $value = json_encode(['single' => $single, 'period' => $period]);
                
                // 检查是否存在
                $exists = Db::name('config')
                    ->where('group', 'global_limits')
                    ->where('name', $key)
                    ->find();
                
                if ($exists) {
                    Db::name('config')
                        ->where('id', $exists['id'])
                        ->update(['value' => $value, 'update_time' => time()]);
                } else {
                    Db::name('config')->insert([
                        'name' => $key,
                        'group' => 'global_limits',
                        'title' => $limitNames[$index] . '限额',
                        'tip' => '游戏 ' . $limitNames[$index] . ' 的限额配置',
                        'type' => 'text',
                        'value' => $value,
                        'rule' => '',
                        'extend' => '',
                        'allow_del' => 1,
                        'weigh' => 0,
                        'create_time' => time(),
                        'update_time' => time(),
                    ]);
                }
            }
            
            Db::commit();
            
            // 清理缓存
            try {
                \think\facade\Cache::delete('global_limits');
            } catch (\Exception $e) {
                \think\facade\Log::warning('清理缓存失败：' . $e->getMessage());
            }
            
            $this->success('保存成功');
        } catch (\Exception $e) {
            Db::rollback();
            \think\facade\Log::error('全局限额保存失败：' . $e->getMessage());
            $this->error('保存失败：' . $e->getMessage());
        }
    }

    /**
     * 重置为默认值
     */
    public function reset(): void
    {
        try {
            Db::name('config')
                ->where('group', 'global_limits')
                ->delete();
            
            $this->success('已重置为默认值（不限制）');
        } catch (\Exception $e) {
            $this->error('重置失败：' . $e->getMessage());
        }
    }

    /**
     * 获取游戏名称
     */
    private function getGameName(string $key): string
    {
        $names = [
            'six_tm' => '特码',
            'six_liangmian' => '两面',
            'six_bose' => '波色',
            'six_texiao' => '特肖',
            'six_liuxiao' => '六肖',
        ];
        return $names[$key] ?? $key;
    }
}
