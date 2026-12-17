<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;

Artisan::command('cine:ready', function () {
    app('encrypter');
    DB::select('select 1');
    Redis::connection()->ping();
})->purpose('Verificar a conexão com PostgreSQL e Redis');
