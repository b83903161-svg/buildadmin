<?php
declare(strict_types=1);
namespace modules\plantask\library;

use think\facade\Config;

/**
 * redis
 */
class Redis
{

    private static $instances = [];

    /**
     * 获取redi单例
     */
    public static function instance($id=0)
    {
        if(empty(self::$instances[$id])){
            self::$instances[$id] = self::getConnect($id);
        }
        return self::$instances[$id];
    }
    
    /**
     * 获取redis新连接
     * 在onWorkerStart前后使用redis连接单例会产生读取错误问题
     */
    public static function getConnect($id)
    {
        try {
            $options = Config::get('plantask.redis');
            if(!$options){
                throw new \think\Exception('redis configuration not found!');
            }
            $redis = new \Redis;
            $redis->pconnect($options['host'], (int) $options['port'], (int) $options['timeout'], 'persistent_id_' . $id);
            
            if ('' != $options['password']) {
                $redis->auth($options['password']);
            }
            $redis->select((int)$options['select']);
            
            return $redis;
        } catch (\Throwable $th) {
            throw new \think\Exception('Redis连接失败：' . $th->getMessage());
        }
        
    }

    public function __destruct()
    {
        try {
            foreach($this->instances as $instance){
                $instance->close();
            }
        } catch (\Throwable $th) {
            
        }
    }
    
}