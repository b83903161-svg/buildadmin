<?php
// 全局投注限额配置
// 键名对应 Plays->name_key，例如：six_tm, six_liangmian, six_bose, six_texiao, six_liuxiao
// single: 单个投注项最大金额（元），0 表示不启用
// period: 每期总投注额最大金额（元），0 表示不启用
return [
    'six_tm' => [
        'single' => 0,
        'period' => 0,
    ],
    'six_liangmian' => [
        'single' => 0,
        'period' => 0,
    ],
    'six_bose' => [
        'single' => 0,
        'period' => 0,
    ],
    'six_texiao' => [
        'single' => 0,
        'period' => 0,
    ],
    'six_liuxiao' => [
        'single' => 0,
        'period' => 0,
    ],
];
