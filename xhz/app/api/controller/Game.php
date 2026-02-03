<?php

namespace app\api\controller;

use Throwable;
use app\common\controller\Frontend;
use app\common\model\Plays;
use app\common\model\Codes;
use app\common\model\Zodiac;
use think\facade\Db;

/**
 * 游戏相关接口
 */
class Game extends Frontend
{
    /**
     * 不需要登录即可访问
     */
    protected array $noNeedLogin = ['plays'];
    
    /**
     * 获取玩法列表和选项
     * 根据不同的玩法类型，返回对应的选项数据
     * 
     * @throws Throwable
     */
    
    public function plays(): void
    {
        // 获取游戏ID（从请求参数或默认值）
        $gamesId = $this->request->param('games_id', 1, 'intval');
        
        \think\facade\Log::info('获取玩法列表请求', ['games_id' => $gamesId]);
        
        // 查询启用的玩法（使用表前缀）
        $plays = Db::name('plays')
            ->where('games_id', $gamesId)
            ->where('switch', 1)
            ->order('weigh', 'desc')
            ->select()
            ->toArray();
        
        \think\facade\Log::info('查询到玩法数量', ['count' => count($plays)]);
        
        $result = [];
        
        foreach ($plays as $play) {
            $playData = [
                'id' => $play['id'],
                'name' => $play['name'],
                'name_key' => $play['name_key'],
                'odds' => $play['odds'],
                'min_limit' => $play['min_limit'],
                'max_limit' => $play['max_limit'],
                'min_number' => $play['min_number'],
                'max_number' => $play['max_number'],
                'text' => $play['text'],
                'options' => [],
            ];
            
            // 根据玩法类型处理选项
            switch ($play['name_key']) {
                case 'six_tm': // 特码
                    // 从 codes 表获取 code 和 color，赔率使用 plays 表的
                    $codes = Db::name('codes')
                        ->field('id,code,color')
                        ->order('number', 'asc')
                        ->select()
                        ->toArray();
                    foreach ($codes as $code) {
                        $playData['options'][] = [
                            'id' => $code['id'],
                            'label' => $code['code'],
                            'value' => $code['code'],
                            'color' => $code['color'], // 波色：red, blue, green
                            'odds' => $play['odds'], // 特码的赔率使用 plays 表的
                        ];
                    }
                    break;
                    
                case 'six_liangmian': // 两面
                    // 大、小、单、双
                    $liangmianOptions = [
                        ['label' => '大', 'value' => '大', 'odds' => $play['odds']],
                        ['label' => '小', 'value' => '小', 'odds' => $play['odds']],
                        ['label' => '单', 'value' => '单', 'odds' => $play['odds']],
                        ['label' => '双', 'value' => '双', 'odds' => $play['odds']],
                    ];
                    foreach ($liangmianOptions as $index => $option) {
                        $playData['options'][] = [
                            'id' => $index + 1,
                            'label' => $option['label'],
                            'value' => $option['value'],
                            'odds' => $option['odds'],
                        ];
                    }
                    break;
                    
                case 'six_texiao': // 特肖
                case 'six_liuxiao': // 六肖
                    // 从 zodiac 表获取 name，按照id从小到大排序
                    $zodiacs = Db::name('zodiac')
                        ->where('games_id', $gamesId)
                        ->where('switch', 1)
                        ->field('id,name')
                        ->order('id', 'asc') // 按照id从小到大排序
                        ->select()
                        ->toArray();
                    foreach ($zodiacs as $zodiac) {
                        $playData['options'][] = [
                            'id' => $zodiac['id'],
                            'label' => $zodiac['name'],
                            'value' => $zodiac['name'],
                            'odds' => $play['odds'],
                        ];
                    }
                    break;
                    
                case 'six_bose': // 波色
                    // 红、蓝、绿
                    $boseOptions = [
                        ['label' => '红', 'value' => '红', 'odds' => $play['odds']],
                        ['label' => '蓝', 'value' => '蓝', 'odds' => $play['odds']],
                        ['label' => '绿', 'value' => '绿', 'odds' => $play['odds']],
                    ];
                    foreach ($boseOptions as $index => $option) {
                        $playData['options'][] = [
                            'id' => $index + 1,
                            'label' => $option['label'],
                            'value' => $option['value'],
                            'odds' => $option['odds'],
                        ];
                    }
                    break;
            }
            
            $result[] = $playData;
        }
        
        \think\facade\Log::info('玩法列表返回', ['plays_count' => count($result)]);
        
        $this->success('', [
            'plays' => $result,
        ]);
    }
    
    /**
     * 获取开奖记录
     * 获取已开奖的历史记录
     * 
     * @throws Throwable
     */
    public function lotteryHistory(): void
    {
        $gamesId = $this->request->param('games_id', 1, 'intval');
        $page = $this->request->param('page', 1, 'intval');
        $limit = $this->request->param('limit', 20, 'intval');
        
        $lotteryModel = new \app\common\model\Lottery();
        
        // 查询已开奖的记录（status = 4）
        $res = $lotteryModel
            ->withJoin(['games'], 'left')
            ->visible(['games' => ['name']])
            ->where('games_id', $gamesId)
            ->where('status', '4') // 已开奖
            ->order('id', 'desc')
            ->paginate([
                'list_rows' => $limit,
                'page' => $page,
            ]);
        
        $this->success('', [
            'list' => $res->items(),
            'total' => $res->total(),
            'page' => $page,
            'limit' => $limit,
        ]);
    }
}

