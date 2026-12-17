<?php

$proxies = preg_split('/\s*,\s*/', trim((string) env('CINE_TRUSTED_PROXIES', '')), -1, PREG_SPLIT_NO_EMPTY);

foreach ($proxies as $proxy) {
    if (filter_var($proxy, FILTER_VALIDATE_IP) === false) {
        throw new InvalidArgumentException('CINE_TRUSTED_PROXIES deve conter somente endereços IP explícitos.');
    }
}

return ['proxies' => $proxies];
