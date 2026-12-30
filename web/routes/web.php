<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\DemoController;
use App\Http\Controllers\FeedbackController;
use App\Http\Controllers\GameController;
use App\Http\Controllers\MessageController;
use App\Http\Controllers\PlayerController;
use App\Http\Controllers\RulesController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\TrustController;
use App\Http\Controllers\TutorialController;
use Illuminate\Support\Facades\Route;

// No number longer than the database can look up: anything else is simply not found.
Route::patterns(['game' => '\d{1,18}', 'phase' => '\d{1,18}', 'seat' => '\d{1,18}', 'number' => '\d{1,9}', 'step' => '\d{1,9}']);

Route::get('/rules', RulesController::class);
Route::inertia('/privacy', 'Privacy');

Route::get('/demo', [TrustController::class, 'show']);
Route::get('/demo/year', [DemoController::class, 'show']);
Route::middleware('throttle:demo')->group(function () {
    Route::post('/demo', [TrustController::class, 'choose']);
    Route::post('/demo/restart', [TrustController::class, 'restart']);
    Route::post('/demo/year', [DemoController::class, 'play']);
    Route::post('/demo/year/restart', [DemoController::class, 'restart']);
});
Route::post('/feedback', [FeedbackController::class, 'store'])->middleware('throttle:feedback'); // demo players have no account

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'show'])->defaults('mode', 'login')->name('login');
    Route::get('/register', [AuthController::class, 'show'])->defaults('mode', 'register');
    Route::get('/forgot-password', [AuthController::class, 'show'])->defaults('mode', 'forgot');
    Route::get('/reset-password/{token}', [AuthController::class, 'show'])->defaults('mode', 'reset')->name('password.reset');

    Route::middleware('throttle:auth')->group(function () {
        Route::post('/login', [AuthController::class, 'login']);
        Route::post('/register', [AuthController::class, 'register']);
        Route::post('/forgot-password', [AuthController::class, 'sendResetLink']);
        Route::post('/reset-password', [AuthController::class, 'resetPassword']);
    });
});

Route::middleware('auth')->group(function () {
    Route::get('/settings', [SettingsController::class, 'show']);
    Route::put('/settings', [SettingsController::class, 'update']);
    Route::middleware('throttle:6,1')->group(function () {
        Route::put('/account/password', [AccountController::class, 'password']);
        Route::put('/account/email', [AccountController::class, 'email']);
        Route::delete('/account', [AccountController::class, 'destroy']);
    });
    Route::post('/devices', [SettingsController::class, 'addDevice']);
    Route::delete('/devices', [SettingsController::class, 'removeDevice']);
    Route::get('/feedback', [FeedbackController::class, 'index']);
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/verify-email/{id}/{hash}', [AuthController::class, 'verify'])->middleware(['signed', 'throttle:6,1'])->name('verification.verify');
    Route::post('/verify-email', [AuthController::class, 'sendVerification'])->middleware('throttle:mail');

    Route::get('/tutorial/leave', [TutorialController::class, 'leave']);
    Route::get('/tutorial/{step?}', [TutorialController::class, 'show']);
    Route::post('/tutorial/{step}', [TutorialController::class, 'play'])->middleware('throttle:60,1');

    Route::get('/', [GameController::class, 'index']);
    Route::post('/games', [GameController::class, 'store'])->middleware('throttle:20,1');
    Route::get('/join/{code}', [GameController::class, 'invite'])->name('games.invite');
    Route::get('/games/{game}/{number?}', [GameController::class, 'show'])->name('games.show')
        ->missing(fn () => redirect('/')->with('status', 'That game is gone. The host may have cancelled it.'));
    Route::get('/games/{game}/messages/{conversation?}', [GameController::class, 'messages'])->scopeBindings()->name('games.messages');
    Route::middleware('throttle:messages')->group(function () {
        Route::post('/games/{game}/messages', [MessageController::class, 'write']);
        Route::post('/conversations/{conversation}/messages', [MessageController::class, 'reply']);
        Route::post('/games/{game}/intercepts', [MessageController::class, 'intercept']);
    });
    Route::middleware('throttle:game')->group(function () {
        Route::put('/conversations/{conversation}/read', [MessageController::class, 'read']);
        Route::put('/conversations/{conversation}/mute', [MessageController::class, 'mute']);
        Route::post('/games/{game}/join', [GameController::class, 'join']);
        Route::post('/games/{game}/fill', [GameController::class, 'fill']);
        Route::post('/games/{game}/leave', [GameController::class, 'leave']);
        Route::post('/games/{game}/resign', [GameController::class, 'resign']);
        Route::post('/games/{game}/rematch', [GameController::class, 'rematch']);
        Route::put('/games/{game}/seen', [GameController::class, 'seen']);
        Route::put('/games/{game}/notes', [GameController::class, 'notes']);
        Route::put('/phases/{phase}/orders', [GameController::class, 'saveOrders']);
        Route::put('/phases/{phase}/draw', [GameController::class, 'voteDraw']);
        Route::put('/phases/{phase}/time', [GameController::class, 'voteTime']);
        Route::post('/seats/{seat}/take', [GameController::class, 'takeSeat']);
    });
    Route::post('/practice', [GameController::class, 'practice'])->middleware('throttle:20,1');
    Route::post('/games/{game}/try', [GameController::class, 'try'])->middleware('throttle:60,1');
    Route::get('/players', [PlayerController::class, 'index']);
    Route::get('/players/{user:name}', [PlayerController::class, 'show']);
});

// Runs the same middleware as a real page, so the error page knows who is looking.
Route::fallback(fn () => abort(404));
