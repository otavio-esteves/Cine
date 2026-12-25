<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\CaptionController;
use App\Http\Controllers\CatalogController;
use App\Http\Controllers\EditorialController;
use App\Http\Controllers\EmailCodeController;
use App\Http\Controllers\IdentityController;
use App\Http\Controllers\MediaController;
use App\Http\Controllers\StorageController;
use App\Http\Controllers\VodController;
use App\Http\Middleware\ActiveAccount;
use App\Http\Middleware\ConfirmedSecondFactor;
use App\Vod\EmbeddedVideo;
use App\Vod\VodGateway;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

Route::middleware('throttle:catalog-search')->group(function (): void {
    Route::get('/', [CatalogController::class, 'index'])->name('catalog.home');
    Route::get('/explorar', [CatalogController::class, 'index'])->name('catalog.browse');
    Route::get('/filmes', [CatalogController::class, 'index'])->name('catalog.films');
    Route::get('/series', [CatalogController::class, 'index'])->name('catalog.series');
    Route::get('/curtas', [CatalogController::class, 'index'])->name('catalog.shorts');
    Route::get('/inicio/estantes', [CatalogController::class, 'timeline'])->name('catalog.timeline');
    Route::get('/search', [CatalogController::class, 'index'])->name('catalog.search');
    Route::get('/search/suggestions', [CatalogController::class, 'suggestions'])->name('catalog.suggestions');
    Route::get('/tv', [VodController::class, 'channel'])->name('catalog.tv');
    Route::get('/title/{slug}', [CatalogController::class, 'show'])->name('catalog.title');
    Route::get('/library', [CatalogController::class, 'library'])->name('catalog.library');
    Route::get('/licencas', [CatalogController::class, 'licenses'])->name('catalog.licenses');
    Route::get('/legacy/title/{id}', [CatalogController::class, 'legacy'])->where('id', '[a-z0-9-]{1,120}');
});
Route::post('/library/items', [CatalogController::class, 'libraryItems'])->middleware('throttle:catalog-library')->name('catalog.library.items');
Route::get('/art/{version}', [MediaController::class, 'art'])->whereUuid('version')->middleware('throttle:catalog-art')->name('catalog.art');
Route::get('/highlights', [CatalogController::class, 'highlights'])->middleware('throttle:catalog-highlights');
Route::prefix('conta')->name('account.')->middleware(['auth', ActiveAccount::class])->group(function (): void {
    Route::get('/', [AccountController::class, 'profile'])->name('profile');
    Route::get('/perfil', [AccountController::class, 'details'])->name('details');
    Route::get('/reproducao', [AccountController::class, 'playback'])->name('playback');
    Route::get('/sessoes', [AccountController::class, 'sessions'])->name('sessions');
    Route::post('/nome', [AccountController::class, 'updateName'])->name('name.update');
    Route::post('/avatar', [AccountController::class, 'updateAvatar'])->name('avatar.update');
    Route::middleware('throttle:identity-settings')->group(function (): void {
        Route::post('/email', [AccountController::class, 'updateEmail'])->name('email.update');
        Route::post('/senha', [AccountController::class, 'updatePassword'])->name('password.update');
        Route::post('/sessoes', [AccountController::class, 'revokeSessions'])->name('sessions.revoke');
    });
    Route::post('/email/confirmar', [AccountController::class, 'confirmEmail'])->middleware('throttle:identity-email-confirmation')->name('email.confirm');
});
$vodEnabled = app(VodGateway::class)->enabled();
if ($vodEnabled || EmbeddedVideo::hosts() !== []) {
    Route::middleware('throttle:catalog-search')->group(function (): void {
        Route::get('/watch/{slug}/episodes/{episode}', [VodController::class, 'watch'])->whereUuid('episode')->name('watch.episode');
        Route::get('/watch/{slug}', [VodController::class, 'watch'])->name('watch.title');
    });
}
if ($vodEnabled) {
    Route::post('/playback/{version}/authorize', [VodController::class, 'authorizePlayback'])->whereUuid('version')->middleware('throttle:vod-authorization')->name('playback.authorize');
    Route::get('/captions/{version}/pt-BR.vtt', [CaptionController::class, 'show'])->whereUuid('version')->middleware(['throttle:vod-captions', 'signed:relative'])->name('playback.captions');
    Route::post('/webhooks/media/'.app(VodGateway::class)->provider(), [VodController::class, 'event'])->middleware('throttle:vod-webhook');
}
Route::middleware(['guest', 'throttle:identity-invites'])->group(function (): void {
    Route::get('/invite/{token}', [IdentityController::class, 'join'])->where('token', '[a-zA-Z0-9]{64}')->name('identity.join');
    Route::post('/invite/{token}', [IdentityController::class, 'accept'])->where('token', '[a-zA-Z0-9]{64}');
});
Route::middleware('guest')->group(function (): void {
    Route::get('/login/codigo-email', [EmailCodeController::class, 'challenge'])->name('identity.email-challenge');
    Route::post('/login/codigo-email', [EmailCodeController::class, 'login'])
        ->middleware('throttle:email-code')->name('identity.email-login');
});
Route::prefix('admin')->middleware(['auth', ActiveAccount::class])->group(function (): void {
    Route::get('/security', [IdentityController::class, 'security'])->name('identity.security')->middleware('password.confirm');
    Route::middleware(['password.confirm', 'throttle:identity-settings'])->group(function (): void {
        Route::post('/security/email-code', [EmailCodeController::class, 'sendEnrollment'])->name('identity.email-enroll');
        Route::post('/security/email-code/confirm', [EmailCodeController::class, 'confirmEnrollment'])->name('identity.email-confirm');
    });
    Route::middleware(ConfirmedSecondFactor::class)->group(function (): void {
        Route::get('/', [EditorialController::class, 'index'])->name('admin.index');
        Route::get('/storage', StorageController::class)->name('admin.storage');
        Route::delete('/storage/{version}', [StorageController::class, 'destroy'])->whereUuid('version')->name('admin.storage.destroy');
        Route::delete('/storage/{version}/original', [StorageController::class, 'destroyOriginal'])->whereUuid('version')->name('admin.storage.destroy-original');
        Route::get('/accounts', [IdentityController::class, 'accounts'])->name('identity.accounts')->middleware('password.confirm');
        Route::post('/accounts', [IdentityController::class, 'invite'])->middleware(['password.confirm', 'throttle:identity-provisioning']);
        Route::delete('/accounts/invites/{id}', [IdentityController::class, 'revoke'])->whereNumber('id')
            ->middleware(['password.confirm', 'throttle:identity-provisioning'])->name('identity.invites.revoke');
        Route::post('/accounts/{id}', [IdentityController::class, 'update'])->whereNumber('id')->middleware('password.confirm')->name('identity.accounts.update');
        Route::post('/titles', [EditorialController::class, 'create']);
        Route::get('/titles/new', [EditorialController::class, 'show'])->name('admin.new-title');
        Route::post('/upload', [EditorialController::class, 'saveUpload'])->name('admin.upload.create');
        Route::get('/titles/{title}', [EditorialController::class, 'show'])->whereUuid('title')->name('admin.title');
        Route::get('/titles/{title}/upload', [EditorialController::class, 'show'])->whereUuid('title')->name('admin.upload');
        Route::post('/titles/{title}/upload', [MediaController::class, 'store'])->whereUuid('title')->name('admin.upload.store');
        Route::post('/titles/{title}/files', [EditorialController::class, 'saveUpload'])->whereUuid('title')->name('admin.upload.update');
        Route::post('/titles/{title}', [EditorialController::class, 'update'])->whereUuid('title');
        Route::delete('/titles/{title}', [EditorialController::class, 'destroy'])->whereUuid('title')->name('admin.title.destroy');
        Route::post('/titles/{title}/seasons', [EditorialController::class, 'season'])->whereUuid('title');
        Route::post('/titles/{title}/seasons/{season}', [EditorialController::class, 'seasonVisibility'])->whereUuid('title')->whereNumber('season');
        Route::post('/titles/{title}/episodes', [EditorialController::class, 'episode'])->whereUuid('title');
        Route::post('/titles/{title}/episodes/{episode}', [EditorialController::class, 'episodeVisibility'])->whereUuid(['title', 'episode']);
        Route::post('/titles/{title}/publish', [EditorialController::class, 'publish'])->whereUuid('title');
        Route::post('/titles/{title}/withdraw', [EditorialController::class, 'withdraw'])->whereUuid('title');
        Route::post('/titles/{title}/media', [MediaController::class, 'store'])->whereUuid('title');
        Route::get('/titles/{title}/media/{version}/cover', [MediaController::class, 'previewCover'])->whereUuid(['title', 'version'])->name('admin.cover.preview');
        Route::get('/titles/{title}/media/{version}/progress', [VodController::class, 'progress'])->whereUuid(['title', 'version'])->name('admin.video.progress');
        Route::post('/titles/{title}/media/{version}/cancel', [VodController::class, 'cancelUpload'])->whereUuid(['title', 'version'])->name('admin.video.cancel');
        Route::prefix('/titles/{title}/media/{version}/captions')->group(function (): void {
            Route::post('/', [CaptionController::class, 'store'])->whereUuid(['title', 'version']);
            Route::post('/withdraw', [CaptionController::class, 'withdraw'])->whereUuid(['title', 'version']);
        });
        if (app(VodGateway::class)->enabled()) {
            Route::post('/titles/{title}/media/{version}/upload', [VodController::class, 'upload'])->whereUuid(['title', 'version'])->middleware('throttle:vod-upload')->name('admin.video.ticket');
        }
    });
});

if (app()->environment('local', 'testing')) {
    Route::get('/__cine/verify', function () {
        $marker = DB::table('environment_checks')->where('name', 'installation')->value('value');
        abort_unless(is_string($marker), 503);

        return response()->json([
            'application' => 'cine-laravel',
            'revision' => config('cine.revision'),
            'database_marker' => $marker,
        ])->header('Cache-Control', 'private, no-store');
    });
}
