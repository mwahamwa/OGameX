<?php

return [
    'title' => '每日任務與活動',
    'subtitle' => '完成每日任務以累積任務點數並解鎖獎勵寶箱。',
    'points_today' => '今日點數',
    'ongoing_events' => '進行中的銀河活動',
    'reward_tiers' => '獎勵階級與寶箱',
    'tier_points_req' => '需要 :points 點數',
    'available_tasks' => '可用每日任務',
    'completed' => '已完成',
    'in_progress' => '進行中',
    'claimed' => '已領取',
    'claim' => '領取',
    'no_active_events' => '目前沒有特殊銀河活動。',
    'event_active_until' => '剩餘時間 :time',
    'tasks' => [
        'build_ships' => [
            'title' => '繁忙造船廠',
            'description' => '建造任意類型的 25 艘艦船。',
        ],
        'build_defense' => [
            'title' => '行星護盾',
            'description' => '建造 20 座防禦設施。',
        ],
        'upgrade_building' => [
            'title' => '殖民擴張',
            'description' => '升級或建造 1 座建築或礦場。',
        ],
        'launch_expeditions' => [
            'title' => '探索未知',
            'description' => '派遣 2 支艦隊執行遠征任務。',
        ],
        'recycle_debris' => [
            'title' => '宇宙回收',
            'description' => '派遣 1 支艦隊回收廢墟殘骸。',
        ],
        'spy_planets' => [
            'title' => '銀河情報',
            'description' => '偵察 3 個其他星球或月球。',
        ],
        'send_transports' => [
            'title' => '星際後勤',
            'description' => '派遣 1 支艦隊執行運輸任務。',
        ],
        'earn_honor_points' => [
            'title' => '戰鬥榮譽',
            'description' => '在戰鬥中獲得至少 100 榮譽點數。',
        ],
        'spend_deuterium' => [
            'title' => '重型燃料',
            'description' => '在艦隊航行中消耗至少 2,500 重氫。',
        ],
        'discover_lifeforms' => [
            'title' => '生命形式探索',
            'description' => '發起 2 次生命形式探索任務。',
        ],
        'raid_resources' => [
            'title' => '星際掠奪',
            'description' => '掠奪或採集至少 50,000 資源。',
        ],
    ],
    'rewards' => [
        'tier_1_title' => '階級 1 寶箱（青銅）',
        'tier_2_title' => '階級 2 寶箱（白銀）',
        'tier_3_title' => '階級 3 寶箱（黃金）',
        'tier_4_title' => '階級 4 寶箱（白金）',
        'tier_5_title' => '階級 5 寶箱（大師）',
        'claim_success' => '成功領取獎勵！',
        'claim_error_already' => '此獎勵已經領取過了。',
        'claim_error_points' => '任務點數不足，無法領取此階級獎勵。',
        'milestone_not_found' => '找不到里程碑獎勵。',
    ],
    'connection_error' => '連線錯誤',
];
