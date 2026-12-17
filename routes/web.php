<?php

use App\Http\Controllers\CaptionController;
use App\Http\Controllers\CatalogController;
use App\Http\Controllers\EditorialController;
use App\Http\Controllers\IdentityController;
use App\Http\Controllers\MediaController;
use App\Http\Controllers\VodController;
use App\Http\Middleware\ActiveAccount;
use App\Http\Middleware\ConfirmedSecondFactor;
use App\Vod\VodGateway;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

Route::get('/', [CatalogController::class, 'index'])->name('catalog.home');
Route::get('/explorar', [CatalogController::class, 'index'])->name('catalog.browse');
Route::get('/filmes', [CatalogController::class, 'index'])->name('catalog.films');
Route::get('/series', [CatalogController::class, 'index'])->name('catalog.series');
Route::get('/curtas', [CatalogController::class, 'index'])->name('catalog.shorts');
Route::get('/search', [CatalogController::class, 'index'])->name('catalog.search')->middleware('throttle:catalog-search');
Route::get('/search/suggestions', [CatalogController::class, 'suggestions'])->name('catalog.suggestions')->middleware('throttle:catalog-search');
Route::get('/title/{slug}', [CatalogController::class, 'show'])->name('catalog.title');
Route::get('/art/{version}', [MediaController::class, 'art'])->whereUuid('version')->name('catalog.art');
Route::get('/library', [CatalogController::class, 'library'])->name('catalog.library');
Route::view('/licencas', 'catalog.licenses')->name('catalog.licenses');
Route::get('/highlights', [CatalogController::class, 'highlights'])->middleware('throttle:catalog-highlights');
Route::get('/legacy/title/{id}', [CatalogController::class, 'legacy'])->where('id', '[a-z0-9-]{1,80}');
if (app(VodGateway::class)->enabled()) {
    Route::get('/watch/{slug}/episodes/{episode}', [VodController::class, 'watch'])->whereUuid('episode')->name('watch.episode');
    Route::get('/watch/{slug}', [VodController::class, 'watch'])->name('watch.title');
    Route::post('/playback/{version}/authorize', [VodController::class, 'authorizePlayback'])->whereUuid('version')->middleware('throttle:vod-authorization')->name('playback.authorize');
    Route::get('/captions/{version}/pt-BR.vtt', [CaptionController::class, 'show'])->whereUuid('version')->middleware('signed:relative')->name('playback.captions');
    Route::get('/__cine/vod/allowed/{version}', [VodController::class, 'allowed'])->whereUuid('version');
    Route::post('/webhooks/media/'.app(VodGateway::class)->provider(), [VodController::class, 'event'])->middleware('throttle:vod-webhook');
}
Route::middleware(['guest', 'throttle:identity-invites'])->group(function (): void {
    Route::get('/invite/{token}', [IdentityController::class, 'join'])->where('token', '[a-zA-Z0-9]{64}')->name('identity.join');
    Route::post('/invite/{token}', [IdentityController::class, 'accept'])->where('token', '[a-zA-Z0-9]{64}');
});
Route::prefix('admin')->middleware(['auth', ActiveAccount::class])->group(function (): void {
    Route::get('/security', [IdentityController::class, 'security'])->name('identity.security')->middleware('password.confirm');
    Route::middleware(ConfirmedSecondFactor::class)->group(function (): void {
        Route::get('/', [EditorialController::class, 'index'])->name('admin.index');
        Route::get('/accounts', [IdentityController::class, 'accounts'])->name('identity.accounts')->middleware('password.confirm');
        Route::post('/accounts', [IdentityController::class, 'invite'])->middleware('password.confirm');
        Route::post('/accounts/{id}', [IdentityController::class, 'update'])->whereNumber('id')->middleware('password.confirm');
        Route::post('/titles', [EditorialController::class, 'create']);
        Route::get('/titles/{title}', [EditorialController::class, 'show'])->whereUuid('title')->name('admin.title');
        Route::post('/titles/{title}', [EditorialController::class, 'update'])->whereUuid('title');
        Route::post('/titles/{title}/seasons', [EditorialController::class, 'season'])->whereUuid('title');
        Route::post('/titles/{title}/seasons/{season}', [EditorialController::class, 'seasonVisibility'])->whereUuid('title')->whereNumber('season');
        Route::post('/titles/{title}/episodes', [EditorialController::class, 'episode'])->whereUuid('title');
        Route::post('/titles/{title}/episodes/{episode}', [EditorialController::class, 'episodeVisibility'])->whereUuid(['title', 'episode']);
        Route::post('/titles/{title}/publish', [EditorialController::class, 'publish'])->whereUuid('title');
        Route::post('/titles/{title}/withdraw', [EditorialController::class, 'withdraw'])->whereUuid('title');
        Route::post('/titles/{title}/media', [MediaController::class, 'store'])->whereUuid('title');
        Route::post('/titles/{title}/media/{version}/review', [MediaController::class, 'review'])->whereUuid(['title', 'version']);
        Route::post('/titles/{title}/media/{version}/approve', [MediaController::class, 'approve'])->whereUuid(['title', 'version']);
        Route::post('/titles/{title}/media/{version}/revoke', [MediaController::class, 'revoke'])->whereUuid(['title', 'version']);
        Route::prefix('/titles/{title}/media/{version}/captions')->group(function (): void {
            Route::post('/', [CaptionController::class, 'store'])->whereUuid(['title', 'version']);
            Route::get('/', [CaptionController::class, 'preview'])->whereUuid(['title', 'version'])->name('admin.captions.preview');
            Route::post('/review', [CaptionController::class, 'review'])->whereUuid(['title', 'version']);
            Route::post('/approve', [CaptionController::class, 'approve'])->whereUuid(['title', 'version']);
            Route::post('/revoke', [CaptionController::class, 'revoke'])->whereUuid(['title', 'version']);
        });
        if (app(VodGateway::class)->enabled()) {
            Route::post('/titles/{title}/media/{version}/upload', [VodController::class, 'upload'])->whereUuid(['title', 'version'])->middleware('throttle:vod-upload');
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
