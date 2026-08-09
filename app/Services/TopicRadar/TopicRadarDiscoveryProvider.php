<?php

namespace App\Services\TopicRadar;

use App\Models\TopicRadarKeyword;
use App\Models\TopicRadarRule;

interface TopicRadarDiscoveryProvider
{
    public function search(TopicRadarRule $rule, TopicRadarKeyword $keyword, string $platform): array;
}
