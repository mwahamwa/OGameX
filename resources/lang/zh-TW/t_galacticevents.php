<?php

return [
    'title' => '星系事件',
    'manage_events' => '星系事件與倍率管理',
    'lead_desc' => '啟用或停用全宇宙範圍的特殊事件。獎勵與倍率會即時套用。',
    'status_updated' => '星系事件狀態已更新！',
    'active' => '啟用中',
    'inactive' => '未啟用',
    'hours' => '小時',
    'days' => '天',
    'activate' => '啟用',
    'deactivate' => '停用',
    'activate_duration' => '啟用時長（小時）：',
    'activated_success' => '事件 :name 已啟用 :hours 小時。',
    'deactivated_success' => '事件 :name 已停用。',
    'events' => [
        'debris_field_boost' => [
            'name' => '星系殘骸事件',
            'description' => '被摧毀的艦船和防禦有 70% 會轉化為殘骸場，而非通常的 30%。',
            'bonus_text' => '殘骸 70%',
        ],
        'expedition_dark_matter_multiplier' => [
            'name' => '暗物質狂潮',
            'description' => '遠征中發現的暗物質乘以 9 倍！',
            'bonus_text' => '暗物質 x9',
        ],
        'research_speed_boost' => [
            'name' => '科學突破',
            'description' => '所有科技研究的完成速度提高 25%。',
            'bonus_text' => '研究 +25%',
        ],
        'moonshot_boost' => [
            'name' => '宇宙連珠',
            'description' => '月球生成機率提高 +20%（最高 30%）。',
            'bonus_text' => '月球 +20%',
        ],
        'merchant_discount' => [
            'name' => '星際商人市集',
            'description' => '所有商人與進出口的暗物質費用享有 50% 折扣。',
            'bonus_text' => '商人 -50%',
        ],
    ],
];
