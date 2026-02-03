<?php

declare(strict_types=1);

namespace modules\plantask\library;

use app\admin\model\Plantask;
use app\admin\model\PlantaskLog;
use think\facade\Config;
use Workerman\Lib\Timer;
use modules\plantask\library\Redis;
use think\facade\Db;

class Task
{

    /**
     * 开启进程数量，IO密集型任务建议开启cpu线程数的3-6倍
     */
    public static $processes;

    /**
     * 监听新任务间隔时间（s）
     */
    public static $listenTaskInterval;

    /**
     * 消费任务间隔时间（s）
     */
    public static $interval;

    /**
     * 任务分配模式，round（轮询：根据任务ID依次分配），random（随机：随机分配空闲进程）
     */
    public static $loadBalance;

    public static $debug;

    // 轮询模式
    private const LOAD_BALANCE_ROUND = 'round';
    // 随机模式
    private const LOAD_BALANCE_RANDOM = 'random';

    //日志文件位置
    public static $logFile;

    // 初始化状态
    public const TASK_QUEUE_READY = 'task:queue:ready';
    // 队列进程数量
    public const TASK_QUEUE_COUNT = 'task:queue:count';
    // 任务队列
    public const TASK_QUEUE_WORKER_ID = 'task:queue:workerId:';
    // 发布任务时间
    public const TASK_DISTRIBUTE_TIME = 'task:distribute:time';

    //执行类方法
    private const TYPE_METHOD = 'method';
    //访问url
    private const TYPE_URL = 'url';
    //执行sql
    private const TYPE_SQL = 'sql';

    //定时器风格
    public const TIMER_STYLE = 'TIMER';
    //crontab风格
    public const CRON_STYLE = 'CRON';



    /**
     * 初始化Task类
     */
    public static function init($is_win = false)
    {
        $config = Config::get('plantask');
        self::$processes = $is_win === true ? 1 : ($config['processes'] ?? 8);
        self::$listenTaskInterval = $config['listen_task_interval'] ?? 1;
        self::$interval = $config['interval'] ?? 1;
        self::$loadBalance = $config['load_balance'] ?? self::LOAD_BALANCE_RANDOM;
        self::$debug = $config['debug'] ?? false;
        if (!in_array(self::$loadBalance, [self::LOAD_BALANCE_ROUND, self::LOAD_BALANCE_RANDOM])) {
            throw new \think\Exception('load_balance参数错误');
        }
        if (!empty($config['logFile'])) {
            self::$logFile = $config['logFile'];
        }
    }


    /**
     * 添加任务
     * @param string $task_name 任务名称
     * @param string $type 任务类型，method=执行类方法,url=访问url
     * @param string $goal 类方法 \\命名空间\\类@方法，方法中返回false则停止任务 | 访问url，请求类型默认为GET，指定请求类型，格式:请求方式@URL,如(POST https://www.baidu.com)
     * @param array $params 参数
     * @param int $repeat_times default 1 重复执行次数，0=一直执行
     * @param string $rule default '300' 执行时间间隔，单位秒 | cron表达式，如：1 * * * *(每小时的第1分执行)
     * @param int $run_time default time() 执行时间，默认立即执行
     * @param string $remark default '' 任务备注
     * @param int $weigh default 0 排序，降序
     */
    public static function add(
        string $task_name,
        string $type,
        ?string $goal = '',
        ?string $params = '',
        ?int $repeat_times = 1,
        ?string $rule = '300',
        ?int $run_time = 0,
        ?string $remark = '',
        ?int $weigh = 0,
        ?string $class_method = null, //兼容v1
        ?string $url = null, //兼容v1
        ?int $interval = null //兼容v1
    ) {
        //兼容V1版本
        if (!is_null($class_method)) {
            $goal = $class_method;
        } else if (!is_null($url)) {
            $goal = $url;
        }
        if (!is_null($interval)) {
            $rule = (string)$interval;
        }
        switch ($type) {
            case self::TYPE_METHOD:
                self::checkClassMethod($goal);
                break;
            case self::TYPE_URL:
                self::checkUrl($goal);
                break;
            case self::TYPE_SQL:

                break;
            default:
                throw new \think\Exception('任务类型暂不支持');
                break;
        }

        if ($repeat_times !== 1) {
            self::getTaskStyleByRule($rule);
        }

        $plantask = new Plantask();
        $plantask->task_name = $task_name;
        $plantask->type = $type;
        $plantask->goal = $goal;
        $plantask->params = $params;
        $plantask->repeat_times = max($repeat_times, 0);
        $plantask->rule = $rule;
        $plantask->add_time = time();
        $plantask->run_time = max($run_time, $plantask->add_time);
        $plantask->remark = trim($remark);
        $plantask->weigh = $weigh;
        $plantask->save();

        return $plantask->id;
    }


    /**
     * 编辑任务
     * @param string $task_id 任务ID
     * @param array $data 修改的数据
     */
    public static function edit(int $task_id, array $data)
    {
        if (!empty($data['type'])) {
            switch ($data['type']) {
                case self::TYPE_METHOD:
                    self::checkClassMethod($data['goal']);
                    break;
                case self::TYPE_URL:
                    self::checkUrl($data['goal']);
                    break;
                case self::TYPE_SQL:

                    break;
                default:
                    throw new \think\Exception('任务类型暂不支持');
                    break;
            }
        }
        unset($data['start_id']);
        return Plantask::where('task_id', $task_id)->update($data);
    }


    /**
     * 停止任务
     * @param $task_id 任务ID
     */
    public static function stop(int $task_id)
    {
        $plantask = Plantask::where('task_id', $task_id)->find();
        if (!$plantask) {
            throw new \think\Exception('计划任务不存在');
        }
        if (!in_array($plantask->status, [0, 1, 2, 10])) {
            throw new \think\Exception('当前任务未执行');
        }
        $plantask->status = 3;
        $plantask->save();

        return true;
    }


    /**
     * 启动任务
     * @param $task_id 任务ID
     */
    public static function start(int $task_id)
    {
        $plantask = Plantask::where('task_id', $task_id)->find();
        if (!$plantask) {
            throw new \think\Exception('计划任务不存在');
        }
        if (in_array($plantask->status, [0, 1, 2])) {
            throw new \think\Exception('当前任务已在执行中');
        }

        //执行完成后再次启动任务，清空执行次数
        if ($plantask['repeat_times'] > 0 && $plantask['times'] >= $plantask['repeat_times']) {
            $plantask->times = 0;
        }

        $now_time = time();
        if ($plantask['repeat_times'] !== 1) {

            $task_style = self::getTaskStyleByRule($plantask['rule']);

            //下次执行时间
            if ($plantask['run_time'] < $now_time) {
                if ($task_style === self::CRON_STYLE) {
                    $plantask->run_time = (new Parser())->nextRunTime($plantask['rule']);
                } else if ($task_style === self::TIMER_STYLE) {
                    $plantask->run_time = $plantask['run_time'] + intval($plantask['rule'] * ceil(($now_time - $plantask['run_time']) / $plantask['rule']));
                }
            }
        }

        $plantask->status = 0;
        $plantask->start_id = $plantask['start_id'] + 1;
        $plantask->save();

        return true;
    }


    /**
     * 删除任务
     * @param $task_id 任务ID
     */
    public static function delete(int $task_id)
    {
        $plantask = Plantask::where('task_id', $task_id)->find();
        if (!$plantask) {
            throw new \think\Exception('计划任务不存在');
        }
        if (in_array($plantask->status, [0, 1, 2])) {
            throw new \think\Exception('当前任务执行中，请先停止任务');
        }
        $plantask->delete();

        return true;
    }


    /**
     * 检查类方法是否定义
     */
    public static function checkClassMethod($class_method)
    {
        if (empty($class_method) || mb_strpos($class_method, '@') === false) {
            throw new \think\Exception('请检查类方法格式');
        }
        [$class, $method] = explode('@', $class_method);

        if (!method_exists($class, $method)) {
            throw new \think\Exception('请先定义类方法');
        }
        return [$class, $method];
    }


    /**
     * 检查类方法是否存在
     */
    public static function checkUrl($url)
    {
        $request_method = 'GET';
        if (str_starts_with(mb_strtoupper($url), 'POST ')) {
            $request_method = 'POST';
            $url = mb_substr($url, 5);
        } else if (str_starts_with(mb_strtoupper($url), 'GET ')) {
            $request_method = 'GET';
            $url = mb_substr($url, 4);
        }
        $url = trim($url);
        validate(['url' => 'url'])->check(compact('url'));
        return [$request_method, $url];
    }

    /**
     * 验证cron表达式是否正确
     */
    public static function checkCronRule($cron_rule)
    {
        if (! preg_match('/^((\*(\/[0-9]+)?)|[0-9\-\,\/]+)\s+((\*(\/[0-9]+)?)|[0-9\-\,\/]+)\s+((\*(\/[0-9]+)?)|[0-9\-\,\/]+)\s+((\*(\/[0-9]+)?)|[0-9\-\,\/]+)\s+((\*(\/[0-9]+)?)|[0-9\-\,\/]+)$/i', trim($cron_rule))) {
            throw new \think\Exception('请检查cron表达式格式');
        }
        return true;
    }


    /**
     * 获取任务风格
     */
    public static function getTaskStyleByRule($rule)
    {
        $rule = trim($rule);
        if (empty($rule)) {
            // throw new \think\Exception('执行规则不能为空');
            return null;
        }

        if (is_numeric($rule)) {
            if (intval($rule) === 0) {
                throw new \think\Exception('执行时间间隔不能为0');
            }
            return self::TIMER_STYLE;
        } else {
            self::checkCronRule($rule);
            return self::CRON_STYLE;
        }
    }


    /**
     * 初始化任务进程，恢复进程意外结束
     */
    public static function initTask()
    {
        $redis = Redis::instance(1);
        $last_count = $redis->get(self::TASK_QUEUE_COUNT) ?: 0;
        if ($last_count > 0) {
            //删除旧的任务列表
            for ($i = 1; $i < $last_count; $i++) {
                $redis->del(self::TASK_QUEUE_WORKER_ID . $i);
            }
        }
        $redis->set(self::TASK_QUEUE_COUNT, max(self::$processes - 1, 1));

        //等待恢复
        Plantask::whereIn('status', [1, 2])->update([
            'status'    =>  10,
            'last_time' =>  time()
        ]);

        //初始化完成
        $redis->set(self::TASK_QUEUE_READY, 1);
    }


    /**
     * 监听新任务
     */
    public static function listenNewTask()
    {
        $now_time = time();
        $redis = Redis::instance(1);
        $redis->set(self::TASK_DISTRIBUTE_TIME, $now_time);
        $tasklist = Plantask::whereIn('status', [0, 10])->where('run_time', '<', $now_time)->order('status desc,run_time asc')->limit(10)->select();
        foreach ($tasklist as $task) {
            self::distributeTask($task);
        }
    }


    /**
     * 分发任务
     * @param $worker_id 进程ID
     */
    public static function distributeTask($task)
    {
        $redis = Redis::instance(1);

        switch (self::$loadBalance) {
            case self::LOAD_BALANCE_ROUND: //轮询
                $worker_id = self::$processes === 1 ? 0 : (($task['task_id'] % (self::$processes - 1)) + 1);
                break;
            case self::LOAD_BALANCE_RANDOM: //随机
                $worker_id = 0;
                break;
        }

        $task_data = [
            'task_id'       =>  $task['task_id'],
            'repeat_times'  =>  $task['repeat_times'],
            'rule'          =>  $task['rule']
        ];

        if (false !== $redis->rPush(self::TASK_QUEUE_WORKER_ID . $worker_id, json_encode($task_data))) {
            if (in_array($task->status, [0, 10])) {
                $task->status = 1;
            }
        } else {
            $task->status = 4;
            $now_time = time();
            PlantaskLog::log(
                task_id: $task['task_id'],
                status: 0,
                start_time: $now_time,
                end_time: $now_time,
                expend_time: 0,
                response: '添加任务队列失败'
            );
        }
        $task->save();
    }


    /**
     * 获取任务
     */
    public static function getTask($worker_id)
    {
        $redis = Redis::instance($worker_id + 1);
        $is_ready = $redis->get(self::TASK_QUEUE_READY);
        if (!$is_ready) return;

        if (self::$loadBalance === self::LOAD_BALANCE_RANDOM) {
            $worker_id = 0;
        }

        $task = $redis->rpop(self::TASK_QUEUE_WORKER_ID . $worker_id);
        if (false === $task) return;

        $task = json_decode($task, true);
        if (!$task || !isset($task['task_id']) || !isset($task['rule']) || !isset($task['repeat_times'])) return;

        try {
            self::handle($task['task_id'], $task['repeat_times'] !== 1);
        } catch (\Throwable $th) {
            $now_time = time();
            Plantask::where('task_id', $task['task_id'])->update([
                'status'                =>  4,
                'last_time'             =>  $now_time
            ]);
            $response = 'error：' . $th->getMessage();
            if (self::$debug) {
                $response .= PHP_EOL . $th->getFile() . '(' . $th->getLine() . '):'  . PHP_EOL . PHP_EOL . $th->getTraceAsString();
            }
            PlantaskLog::log(
                task_id: $task['task_id'],
                status: 0,
                start_time: $now_time,
                end_time: 0,
                expend_time: 0,
                response: $response
            );
        }
    }


    /**
     * 执行任务
     * @param $task_id 任务ID
     * @param $is_repeat 是否重复执行
     * @param $start_id 启动ID号
     */
    public static function handle($task_id, $is_repeat = false, $start_id = 0)
    {
        $task = Plantask::where('task_id', $task_id)->find();
        if (empty($task) || $task->status === 3 || ($start_id > 0 && $task['start_id'] !== $start_id)) {
            return false;
        }

        $plantaskLog = new PlantaskLog();
        $plantaskLog->task_id = $task['task_id'];
        $plantaskLog->status = 1;

        $params = json_decode($task['params'], true);
        if (empty($params)) {
            $params = [];
        }
        $response = null;
        $stop = false;
        $start_time = round(microtime(true) * 1000000);
        try {
            switch ($task['type']) {
                case self::TYPE_METHOD: //执行类方法
                    [$class, $method] = self::checkClassMethod($task['goal']);
                    $params[] = $task['task_id'];
                    //返回false则停止任务
                    $response = call_user_func_array([new $class, $method], $params);
                    if (false === $response) {
                        $stop = true;
                    }
                    break;
                case self::TYPE_URL: //访问URL
                    [$method, $url] = self::checkUrl($task['goal']);
                    $response = Helper::sendRequest($url, $params, $method);
                    break;
                case self::TYPE_SQL: //执行sql
                    $sqls = array_filter(explode(';', $task['goal']));
                    $response = '';
                    $sql_nums = count($sqls);
                    foreach ($sqls as $key => $sql) {
                        $res = Db::execute($sql);
                        if ($sql_nums > 1) {
                            $response .= 'SQL[' . $key + 1 . ']';
                        }
                        if (false === $res) {
                            $response .= 'error：' . Db::getError();
                        } else {
                            $response .= 'successful! 影响记录数：' . $res;
                        }
                        $response .= ';' . PHP_EOL;
                    }
                    break;
                default:
                    throw new \think\Exception('任务类型暂不支持');
                    break;
            }
        } catch (\Throwable $th) {
            $plantaskLog->status = 0;
            $plantaskLog->unread_err = 1;
            $response = 'error: ' . $th->getMessage();
            if (self::$debug) {
                $response .= PHP_EOL . $th->getFile() . '(' . $th->getLine() . '):'  . PHP_EOL . PHP_EOL . $th->getTraceAsString();
            }
        }
        $end_time = round(microtime(true) * 1000000);

        if (!is_string($response)) {
            $response = json_encode($response, JSON_UNESCAPED_UNICODE);
            $response = $response === false ? "Non-stringable response: " . gettype($response) : $response;
        }
        $response = (string)$response;
        $response = mb_strlen($response) > 20000 ? (mb_substr($response, 0, 20000) . '...') : $response;

        $plantaskLog->start_time = intval($start_time / 1000 / 1000);
        $plantaskLog->expend_time = $end_time - $start_time;
        $plantaskLog->end_time = intval($end_time / 1000 / 1000);
        $plantaskLog->response = $response;
        $plantaskLog->save();


        $now_time = time();
        $task->times++;
        $task->last_time = $now_time;
        $task->status = 2;

        //结束任务
        if (false === $is_repeat || ($task['type'] === 'method' && true === $stop) || ($task['repeat_times'] !== 0 && $task['repeat_times'] <= $task['times'])) {
            $task->status = 3;
            $task->save();
            return false;
        }

        $run_time = self::getNextTaskRuntime($task);
        if (!$run_time) {
            $task->status = 3;
            $task->save();
            PlantaskLog::log(
                task_id: $task['task_id'],
                status: 0,
                start_time: $now_time,
                end_time: $now_time,
                expend_time: 0,
                response: 'cron表达式解析失败'
            );
            return false;
        }

        $task->run_time = $run_time;
        $task->save();

        $interval = max($task->run_time - $now_time, 1);
        switch (self::$loadBalance) {
            case self::LOAD_BALANCE_ROUND: //轮询 由当前进程继续执行
                Timer::add($interval, [self::class, 'handle'], [$task['task_id'], true, $task['start_id']], false);
                break;
            case self::LOAD_BALANCE_RANDOM: //随机 重新分配任务
                Timer::add($interval, [self::class, 'distributeTask'], [$task], false);
                break;
            default:
                throw new \think\Exception('负载策略暂不支持');
        }
        return true;
    }


    /**
     * 测试执行
     * @param $task_id 任务ID
     */
    public static function testHandle($task_id)
    {
        $task = Plantask::where('task_id', $task_id)->find();
        if (empty($task)) {
            throw new \think\Exception('任务不存在');
        }

        $plantaskLog = new PlantaskLog();
        $plantaskLog->task_id = $task['task_id'];
        $plantaskLog->status = 1;

        $params = json_decode($task['params'], true);
        if (empty($params)) {
            $params = [];
        }
        $response = null;
        $start_time = round(microtime(true) * 1000000);
        try {
            switch ($task['type']) {
                case self::TYPE_METHOD: //执行类方法
                    [$class, $method] = self::checkClassMethod($task['goal']);
                    $params[] = $task['task_id'];
                    $response = call_user_func_array([new $class, $method], $params);
                    break;
                case self::TYPE_URL: //访问URL
                    [$method, $url] = self::checkUrl($task['goal']);
                    $response = Helper::sendRequest($url, $params, $method);
                    break;
                case self::TYPE_SQL: //执行sql
                    $sqls = array_filter(explode(';', $task['goal']));
                    $response = '';
                    $sql_nums = count($sqls);
                    foreach ($sqls as $key => $sql) {
                        $res = Db::execute($sql);
                        if ($sql_nums > 1) {
                            $response .= 'SQL[' . $key + 1 . ']';
                        }
                        if (false === $res) {
                            $response .= 'error：' . Db::getError();
                        } else {
                            $response .= 'successful! 影响记录数：' . $res;
                        }
                        $response .= ';' . PHP_EOL;
                    }
                    break;
                default:
                    throw new \think\Exception('任务类型暂不支持');
                    break;
            }
        } catch (\Throwable $th) {
            $plantaskLog->status = 0;
            $plantaskLog->unread_err = 1;
            $response = 'error: ' . $th->getMessage();
            $response .= PHP_EOL . $th->getFile() . '(' . $th->getLine() . '):'  . PHP_EOL . PHP_EOL . $th->getTraceAsString();
        }
        $end_time = round(microtime(true) * 1000000);

        if (!is_string($response)) {
            $response = json_encode($response, JSON_UNESCAPED_UNICODE);
            $response = $response === false ? "Non-stringable response: " . gettype($response) : $response;
        }
        $response = (string)$response;
        $response = mb_strlen($response) > 20000 ? (mb_substr($response, 0, 20000) . '...') : $response;

        $plantaskLog->start_time = intval($start_time / 1000 / 1000);
        $plantaskLog->expend_time = $end_time - $start_time;
        $plantaskLog->end_time = intval($end_time / 1000 / 1000);
        $plantaskLog->response = $response;
        $plantaskLog->save();
    }



    public static function getNextTaskRuntime($task)
    {
        $task_style = self::getTaskStyleByRule($task['rule']);
        switch ($task_style) {
            case self::TIMER_STYLE: //时间间隔
                return $task['run_time'] + intval($task['rule']);
            case self::CRON_STYLE: //cron表达式
                return (new Parser())->nextRunTime($task['rule']);
        }
        return false;
    }
}
