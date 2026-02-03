<?php

namespace app\common\library;

use think\facade\Config;

/**
 * Redis工具类
 * 用于直接操作Redis，不依赖Cache facade
 */
class RedisHelper
{
    /**
     * Redis连接实例
     * @var \Redis|null
     */
    protected static ?\Redis $redis = null;

    /**
     * 获取Redis连接实例（单例模式）
     * @return \Redis
     * @throws \Exception
     */
    public static function getInstance(): \Redis
    {
        if (self::$redis === null) {
            if (!extension_loaded('redis')) {
                throw new \Exception('未安装redis扩展');
            }

            // 从配置中获取Redis配置（优先使用buildadmin配置，其次使用plantask配置）
            $config = [];
            try {
                if (class_exists('\think\facade\Config')) {
                    $config = Config::get('buildadmin.token.stores.redis', []);
                    if (empty($config)) {
                        $config = Config::get('plantask.redis', []);
                    }
                }
            } catch (\Exception $e) {
                // Config未初始化时，使用默认配置
                if (function_exists('error_log')) {
                    error_log('RedisHelper: Config未初始化，使用默认配置');
                }
            }

            // 默认配置
            $host = $config['host'] ?? '127.0.0.1';
            $port = $config['port'] ?? 6379;
            $password = $config['password'] ?? '';
            $select = $config['select'] ?? 0;
            $timeout = $config['timeout'] ?? 0;
            $persistent = $config['persistent'] ?? false;

            if (function_exists('error_log')) {
                error_log("RedisHelper: 连接Redis - host={$host}, port={$port}, select={$select}");
            }

            self::$redis = new \Redis();
            
            try {
                if ($persistent) {
                    $connectResult = self::$redis->pconnect($host, $port, $timeout, 'persistent_id_' . $select);
                } else {
                    $connectResult = self::$redis->connect($host, $port, $timeout);
                }
                
                if (!$connectResult) {
                    throw new \Exception("Redis连接失败：host={$host}, port={$port}");
                }

                if (!empty($password)) {
                    self::$redis->auth($password);
                }

                if ($select !== false) {
                    self::$redis->select($select);
                }
                
                // 测试连接
                $pingResult = self::$redis->ping();
                if (function_exists('error_log')) {
                    error_log("RedisHelper: Redis连接成功，ping结果=" . var_export($pingResult, true));
                }
            } catch (\Exception $e) {
                if (function_exists('error_log')) {
                    error_log("RedisHelper: Redis连接异常：" . $e->getMessage());
                }
                self::$redis = null;
                throw $e;
            }
        }

        return self::$redis;
    }

    /**
     * 设置键值
     * @param string $key 键名
     * @param mixed $value 值
     * @param int $expire 过期时间（秒），0表示不过期
     * @return bool
     */
    public static function set(string $key, $value, int $expire = 0): bool
    {
        try {
            $redis = self::getInstance();
            // 将值转换为字符串（Redis只能存储字符串）
            $valueStr = is_numeric($value) ? (string)$value : (string)$value;
            if ($expire > 0) {
                $result = $redis->setex($key, $expire, $valueStr);
            } else {
                $result = $redis->set($key, $valueStr);
            }
            // 记录操作日志（用于调试）
            if (function_exists('error_log')) {
                error_log("Redis set: key={$key}, value={$valueStr}, expire={$expire}, result=" . var_export($result, true));
            }
            return $result;
        } catch (\Exception $e) {
            // 在workerman环境中使用error_log，在普通环境中使用Log
            if (function_exists('error_log')) {
                error_log('Redis set 失败：' . $e->getMessage() . '，堆栈：' . $e->getTraceAsString());
            } else {
                try {
                    \think\facade\Log::error('Redis set 失败：' . $e->getMessage());
                } catch (\Exception $logException) {
                    // Log未初始化时忽略
                }
            }
            return false;
        }
    }

    /**
     * 获取键值
     * @param string $key 键名
     * @return mixed|false
     */
    public static function get(string $key)
    {
        try {
            $redis = self::getInstance();
            $value = $redis->get($key);
            // Redis返回false表示键不存在，null表示键存在但值为空字符串
            if ($value === false) {
                // 检查键是否存在
                if ($redis->exists($key) > 0) {
                    return ''; // 键存在但值为空
                }
                return false; // 键不存在
            }
            // 记录操作日志（用于调试）
            if (function_exists('error_log')) {
                error_log("Redis get: key={$key}, value=" . var_export($value, true));
            }
            return $value;
        } catch (\Exception $e) {
            // 在workerman环境中使用error_log，在普通环境中使用Log
            if (function_exists('error_log')) {
                error_log('Redis get 失败：' . $e->getMessage() . '，堆栈：' . $e->getTraceAsString());
            } else {
                try {
                    \think\facade\Log::error('Redis get 失败：' . $e->getMessage());
                } catch (\Exception $logException) {
                    // Log未初始化时忽略
                }
            }
            return false;
        }
    }

    /**
     * 删除键
     * @param string $key 键名
     * @return bool
     */
    public static function delete(string $key): bool
    {
        try {
            $redis = self::getInstance();
            return $redis->del($key) > 0;
        } catch (\Exception $e) {
            // 在workerman环境中使用error_log，在普通环境中使用Log
            if (function_exists('error_log')) {
                error_log('Redis delete 失败：' . $e->getMessage());
            } else {
                try {
                    \think\facade\Log::error('Redis delete 失败：' . $e->getMessage());
                } catch (\Exception $logException) {
                    // Log未初始化时忽略
                }
            }
            return false;
        }
    }

    /**
     * 检查键是否存在
     * @param string $key 键名
     * @return bool
     */
    public static function exists(string $key): bool
    {
        try {
            $redis = self::getInstance();
            return $redis->exists($key) > 0;
        } catch (\Exception $e) {
            // 在workerman环境中使用error_log，在普通环境中使用Log
            if (function_exists('error_log')) {
                error_log('Redis exists 失败：' . $e->getMessage());
            } else {
                try {
                    \think\facade\Log::error('Redis exists 失败：' . $e->getMessage());
                } catch (\Exception $logException) {
                    // Log未初始化时忽略
                }
            }
            return false;
        }
    }
}

