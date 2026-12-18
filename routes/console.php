<?php

use App\Catalog\Catalog;
use App\Editorial\Audit;
use App\Editorial\LegacyImport;
use App\Models\User;
use App\Operations\RestoreDecisions;
use App\Vod\Playback;
use App\Vod\Reconcile;
use App\Vod\VodGateway;
use Database\Seeders\AuditCatalogSeeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Schedule;
use Symfony\Component\Console\Output\OutputInterface;

Artisan::command('cine:ready', function () {
    app('encrypter');
    if (app()->environment('production') && filter_var(config('cine.vod_enabled'), FILTER_VALIDATE_BOOLEAN) && ! app(VodGateway::class)->enabled()) {
        $this->error('Verifique a origem HTTPS e as duas chaves do gateway de vídeo.');

        return 1;
    }
    DB::select('select 1');
    Redis::connection()->ping();

    return 0;
})->purpose('Verificar a conexão com PostgreSQL e Redis');

Artisan::command('cine:admin {name} {email}', function () {
    $name = trim((string) $this->argument('name'));
    $email = strtolower(trim((string) $this->argument('email')));
    if ($name === '' || mb_strlen($name) > 255 || ! filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 255) {
        $this->error('Informe nome e e-mail válidos.');

        return 1;
    }
    $password = $this->secret('Senha do administrador (mínimo 14 caracteres)');
    $repeat = $this->secret('Confirme a senha');
    if (! is_string($password) || strlen($password) < 14 || $password !== $repeat) {
        $this->error('As senhas devem coincidir e ter ao menos 14 caracteres.');

        return 1;
    }
    DB::transaction(function () use ($name, $email, $password): void {
        DB::statement('LOCK TABLE users IN SHARE ROW EXCLUSIVE MODE');
        abort_if(User::query()->exists(), 409, 'A primeira conta já existe.');
        $user = User::query()->create(compact('name', 'email', 'password') + ['roles' => User::ROLES]);
        Audit::record($user->id, 'identity.bootstrapped', (string) $user->id);
    });
    $this->info('Conta provisionada. Ative o segundo fator no primeiro acesso.');

    return 0;
})->purpose('Provisionar a primeira conta editorial');

Artisan::command('cine:recover-identity {email} {--new-email=}', function () {
    if (! config('cine.restore_mode')) {
        $this->error('Use somente no banco de restauração isolado.');

        return 1;
    }

    $email = strtolower(trim((string) $this->argument('email')));
    $newEmail = strtolower(trim((string) ($this->option('new-email') ?? $email)));
    if (! filter_var($email, FILTER_VALIDATE_EMAIL) || ! filter_var($newEmail, FILTER_VALIDATE_EMAIL) || strlen($newEmail) > 255) {
        $this->error('Informe endereços de e-mail válidos.');

        return 1;
    }

    $password = $this->secret('Nova senha administrativa (mínimo 14 caracteres e máximo 72 bytes)');
    $repeat = $this->secret('Confirme a nova senha');
    if (! is_string($password) || mb_strlen($password) < 14 || strlen($password) > 72 || $password !== $repeat) {
        $this->error('As senhas devem coincidir e respeitar os limites informados.');

        return 1;
    }

    $recovered = DB::transaction(function () use ($email, $newEmail, $password): bool {
        DB::statement('LOCK TABLE users IN SHARE ROW EXCLUSIVE MODE');
        if (User::query()->where('active', true)->whereJsonContains('roles', 'identity')->exists()) {
            return false;
        }
        $user = User::query()->where('email', $email)->whereJsonContains('roles', 'identity')->first();
        if ($user === null || ($newEmail !== $email && User::query()->where('email', $newEmail)->exists())) {
            return false;
        }
        $user->forceFill([
            'active' => true, 'email' => $newEmail, 'password' => $password, 'session_version' => $user->session_version + 1,
            'two_factor_secret' => null, 'two_factor_recovery_codes' => null, 'two_factor_confirmed_at' => null,
            'email_code_confirmed_at' => null, 'remember_token' => null,
        ])->save();
        Audit::record(null, 'identity.operator_recovery', (string) $user->id);

        return true;
    });

    if (! $recovered) {
        $this->error('A recuperação exige uma conta de identidade existente, um endereço disponível e nenhuma conta de identidade ativa.');

        return 1;
    }

    $this->info('Conta recuperada. Cadastre o autenticador antes de acessar o painel.');

    return 0;
})->purpose('Recuperar a administração de um banco restaurado sem conta de identidade ativa');

Artisan::command('cine:reconcile-vod', function () {
    app(Reconcile::class)->run(app(VodGateway::class));
})->purpose('Reconciliar ingestões de vídeo');

Schedule::command('cine:reconcile-vod')->everyMinute()->withoutOverlapping(5)->when(fn () => app(VodGateway::class)->enabled());

Artisan::command('cine:access-decisions', function () {
    foreach (app(RestoreDecisions::class)->export() as $event) {
        $this->output->writeln(json_encode($event, JSON_THROW_ON_ERROR), OutputInterface::OUTPUT_RAW);
    }

    return 0;
})->purpose('Exportar o histórico de decisões de acesso para comparar com a cópia restaurada');

Artisan::command('cine:restore-decisions {file}', function () {
    if (! config('cine.restore_mode')) {
        $this->error('Use somente no banco de restauração isolado.');

        return 1;
    }
    $path = (string) $this->argument('file');
    $file = new SplFileObject($path);
    $restore = app(RestoreDecisions::class);
    foreach ($file as $line) {
        if (is_string($line) && trim($line) !== '') {
            $restore->apply(json_decode($line, true, flags: JSON_THROW_ON_ERROR));
        }
    }
    $restore->finish();

    return 0;
})->purpose('Reaplicar os bloqueios de acesso após restaurar o banco');

Artisan::command('cine:audit-restored', function () {
    if (! app()->environment('local') || ! config('cine.audit_catalog') || ! config('cine.restore_mode')) {
        return 1;
    }
    $catalog = app(Catalog::class);
    $withdrawn = DB::table('titles')->where('id', AuditCatalogSeeder::FILM)->whereNotNull('withdrawn_at')->exists();
    if (! $withdrawn || $catalog->titles()->where('id', AuditCatalogSeeder::FILM)->exists()
        || ! $catalog->titles()->where('id', AuditCatalogSeeder::SERIES)->exists()
        || app(Playback::class)->publicVersion(AuditCatalogSeeder::EPISODE_VIDEO, $catalog) === null) {
        return 1;
    }
    $this->info('Cópia restaurada preserva a retirada e oferece o episódio de controle.');

    return 0;
})->purpose('Verificar as decisões do acervo sintético em uma restauração local');

Artisan::command('cine:import-catalog {file} {--apply}', function () {
    $apply = $this->option('apply') === true;
    $report = app(LegacyImport::class)->execute((string) $this->argument('file'), $apply);
    $this->line(json_encode(['mode' => $apply ? 'apply' : 'preview'] + $report, JSON_THROW_ON_ERROR));

    return $report['conflicts'] === [] ? 0 : 1;
})->purpose('Simular ou importar fichas legadas como rascunhos');
