<?php

/**
 * Provides basic cron syntax parsing functionality
 *
 * @author:  original author Jan Konieczny <jkonieczny@gmail.com>, group@hyperf.io，
 * modified (2025-04-03) by fenglei xjzixyy@163.com
 * @license: http://www.gnu.org/licenses/
 * @license  https://github.com/hyperf/hyperf/blob/master/LICENSE
 */

namespace modules\plantask\library;

/**
 * Class Parser
 * @package Workerman\Crontab
 */
class Parser
{
    /**
     *  Finds next execution time(stamp) parsin crontab syntax.
     *
     * @param string $crontab_string :
     *   0    1    2    3    4
     *   *    *    *    *    *
     *   -    -    -    -    -
     *   |    |    |    |    |
     *   |    |    |    |    +----- day of week (0 - 6) (Sunday=0)
     *   |    |    |    +----- month (1 - 12)
     *   |    |    +------- day of month (1 - 31)
     *   |    +--------- hour (0 - 23)
     *   +----------- min (0 - 59)
     *
     * @param null|int $start_time
     * @throws \InvalidArgumentException
     * @return int|false
     */
    public function nextRunTime($crontab_string, $start_time = null)
    {
        $date = $this->parseDate($crontab_string);
        $start_time = $start_time ? $start_time : time();
        $start_time = $start_time + 60 - $start_time % 60;
        for ($i = 0; $i < 1051200; $i++) {
            $time = $start_time + $i * 60;
            $check = getdate($time);

            if (!in_array($check['minutes'], $date['minutes'])) continue;
            if (!in_array($check['hours'], $date['hours'])) continue;
            if (!in_array($check['mon'], $date['month'])) continue;
            if (!in_array($check['mday'], $date['day'])) continue;
            if (!in_array($check['wday'], $date['week'])) continue;

            return $time;
        }
        return false;
    }


    /**
     * Parse each segment of crontab string.
     */
    protected function parseSegment(string $string, int $min, int $max, ?int $start = null)
    {
        if ($start === null || $start < $min) {
            $start = $min;
        }
        $result = [];
        if ($string === '*') {
            for ($i = $start; $i <= $max; ++$i) {
                $result[] = $i;
            }
        } elseif (strpos($string, ',') !== false) {
            $exploded = explode(',', $string);
            foreach ($exploded as $value) {
                if (strpos($value, '/') !== false || strpos($string, '-') !== false) {
                    $result = array_merge($result, $this->parseSegment($value, $min, $max, $start));
                    continue;
                }
                if (trim($value) === '' || ! $this->between((int) $value, (int) ($min > $start ? $min : $start), (int) $max)) {
                    continue;
                }
                $result[] = (int) $value;
            }
        } elseif (strpos($string, '/') !== false) {
            $exploded = explode('/', $string);
            if (strpos($exploded[0], '-') !== false) {
                [$nMin, $nMax] = explode('-', $exploded[0]);
                $nMin > $min && $min = (int) $nMin;
                $nMax < $max && $max = (int) $nMax;
            } else if (is_numeric($exploded[0])) {
                $min = (int)$exploded[0];
            }
            $start < $min && $start = $min;
            for ($i = $start; $i <= $max;) {
                $result[] = $i;
                $i += $exploded[1];
            }
        } elseif (strpos($string, '-') !== false) {
            $result = array_merge($result, $this->parseSegment($string . '/1', $min, $max, $start));
        } elseif ($this->between((int) $string, $min > $start ? $min : $start, $max)) {
            $result[] = (int) $string;
        }
        return $result;
    }

    /**
     * Determire if the $value is between in $min and $max ?
     */
    private function between(int $value, int $min, int $max): bool
    {
        return $value >= $min && $value <= $max;
    }


    private function parseDate(string $crontab_string): array
    {
        $cron = preg_split('/[\\s]+/i', trim($crontab_string));
        $date = [
            'minutes' => $this->parseSegment($cron[0], 0, 59),
            'hours'   => $this->parseSegment($cron[1], 0, 23),
            'day'     => $this->parseSegment($cron[2], 1, 31),
            'month'   => $this->parseSegment($cron[3], 1, 12),
            'week'    => $this->parseSegment($cron[4], 0, 6),
        ];
        return $date;
    }

    public function checkRule($rule)
    {
        if (!preg_match('/^((\*(\/[0-9]+)?)|[0-9\-\,\/]+)\s+((\*(\/[0-9]+)?)|[0-9\-\,\/]+)\s+((\*(\/[0-9]+)?)|[0-9\-\,\/]+)\s+((\*(\/[0-9]+)?)|[0-9\-\,\/]+)\s+((\*(\/[0-9]+)?)|[0-9\-\,\/]+)$/i', trim($rule))) {
            throw new \think\Exception('cron表达式有误');
        }
        $rule = preg_split('/[\\s]+/i', trim($rule));
        if (count($rule) !== 5) {
            throw new \think\Exception('cron表达式有误');
        }
        if (is_numeric($rule[0]) && ($rule[0] < 0 || $rule[0] > 59)) {
            throw new \think\Exception('“分钟”填写有误');
        }
        if (is_numeric($rule[1]) && ($rule[1] < 0 || $rule[1] > 23)) {
            throw new \think\Exception('“小时”填写有误');
        }
        if (is_numeric($rule[2]) && ($rule[2] < 1 || $rule[2] > 31)) {
            throw new \think\Exception('“日”填写有误');
        }
        if (is_numeric($rule[3]) && ($rule[3] < 1 || $rule[3] > 12)) {
            throw new \think\Exception('“月”填写有误');
        }
        if (is_numeric($rule[4]) && ($rule[4] < 0 || $rule[4] > 6)) {
            throw new \think\Exception('“周”填写有误');
        }
        if ($rule[2] !== '*' && $rule[4] !== '*') {
            throw new \think\Exception('“日”和“周”不能同时填写，其中一个必须为“*”');
        }
        return true;
    }
}
