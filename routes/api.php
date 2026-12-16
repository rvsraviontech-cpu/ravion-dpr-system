<?php

use App\Http\Controllers\Api\V1\Client\AuthController;
use App\Http\Controllers\Api\V1\Client\ProjectController;
use App\Http\Controllers\Api\V1\Client\WorkProgressController;
use App\Http\Controllers\Api\V1\Client\PaymentController;
use App\Http\Controllers\Api\V1\Client\QualityController;
use App\Http\Controllers\Api\V1\Client\DrawingController;
use App\Http\Controllers\Api\V1\Client\DocumentController;
use App\Http\Controllers\Api\V1\Client\DecisionController;
use App\Http\Controllers\Api\V1\Client\ContactController;
use App\Http\Controllers\Api\V1\Client\SupportController;
use App\Http\Controllers\Api\V1\Client\NotificationController;
use App\Http\Controllers\Api\V1\Client\PushTokenController;
use App\Http\Middleware\EnsureClientMobileAccess;
use Illuminate\Support\Facades\Route;

Route::prefix('v1/client')
    ->name('api.v1.client.')
    ->group(function (): void {

        Route::get('/health', function () {
            return response()->json([
                'success' => true,
                'message' =>
                    'My Ravion Client API is available.',
                'data' => [
                    'application' => 'My Ravion',
                    'api_version' => 'v1',
                    'status' => 'available',
                ],
            ]);
        })
            ->middleware('throttle:60,1')
            ->name('health');

        Route::post(
            '/login',
            [AuthController::class, 'login']
        )
            ->middleware('throttle:5,1')
            ->name('login');

        Route::middleware([
            'auth:client_mobile',
            EnsureClientMobileAccess::class
                . ':password-pending',
            'throttle:60,1',
        ])->group(function (): void {

            Route::get(
                '/me',
                [AuthController::class, 'me']
            )->name('me');

            Route::post(
                '/logout',
                [AuthController::class, 'logout']
            )->name('logout');

            Route::put('/change-password', [AuthController::class, 'changePassword'])->middleware('throttle:5,1')->name('change-password');
            Route::post('/logout-all', [AuthController::class, 'logoutAll'])->name('logout-all');
        });

        Route::middleware(['auth:client_mobile', EnsureClientMobileAccess::class, 'throttle:60,1'])->group(function (): void {
            Route::get('/projects', [ProjectController::class, 'index'])->name('projects.index');
            Route::get('/projects/{project}', [ProjectController::class, 'show'])->whereNumber('project')->name('projects.show');
            Route::get('/projects/{project}/dashboard', [ProjectController::class, 'dashboard'])->whereNumber('project')->name('projects.dashboard');
            Route::get('/projects/{project}/work-progress', [WorkProgressController::class, 'show'])->whereNumber('project')->name('projects.work-progress');
            Route::get('/projects/{project}/payments', [PaymentController::class, 'show'])->whereNumber('project')->name('projects.payments');
            Route::get('/projects/{project}/quality', [QualityController::class, 'index'])->whereNumber('project')->name('projects.quality.index');
            Route::get('/projects/{project}/quality/{result}', [QualityController::class, 'show'])->whereNumber(['project', 'result'])->name('projects.quality.show');
            Route::get('/projects/{project}/quality/{result}/evidence/{evidence}', [QualityController::class, 'evidence'])->whereNumber(['project', 'result', 'evidence'])->name('projects.quality.evidence');
            Route::get('/projects/{project}/drawings', [DrawingController::class, 'index'])->whereNumber('project')->name('projects.drawings.index');
            Route::get('/projects/{project}/drawings/{publication}', [DrawingController::class, 'show'])->whereNumber(['project', 'publication'])->name('projects.drawings.show');
            Route::get('/projects/{project}/drawings/{publication}/preview', [DrawingController::class, 'preview'])->whereNumber(['project', 'publication'])->name('projects.drawings.preview');
            Route::get('/projects/{project}/drawings/{publication}/download', [DrawingController::class, 'download'])->whereNumber(['project', 'publication'])->name('projects.drawings.download');
            Route::post('/projects/{project}/drawings/{publication}/respond', [DrawingController::class, 'respond'])->whereNumber(['project', 'publication'])->middleware('throttle:5,1')->name('projects.drawings.respond');
            Route::get('/projects/{project}/documents', [DocumentController::class, 'index'])->whereNumber('project')->name('projects.documents.index');
            Route::get('/projects/{project}/documents/{document}', [DocumentController::class, 'show'])->whereNumber(['project', 'document'])->name('projects.documents.show');
            Route::get('/projects/{project}/documents/{document}/preview', [DocumentController::class, 'preview'])->whereNumber(['project', 'document'])->name('projects.documents.preview');
            Route::get('/projects/{project}/documents/{document}/download', [DocumentController::class, 'download'])->whereNumber(['project', 'document'])->name('projects.documents.download');
            Route::get('/projects/{project}/decisions', [DecisionController::class, 'index'])->whereNumber('project')->name('projects.decisions.index');
            Route::get('/projects/{project}/decisions/{decision}', [DecisionController::class, 'show'])->whereNumber(['project', 'decision'])->name('projects.decisions.show');
            Route::post('/projects/{project}/decisions/{decision}/respond', [DecisionController::class, 'respond'])->whereNumber(['project', 'decision'])->middleware('throttle:5,1')->name('projects.decisions.respond');
            Route::get('/projects/{project}/decisions/{decision}/files/{file}/preview', [DecisionController::class, 'preview'])->whereNumber(['project', 'decision', 'file'])->name('projects.decisions.preview');
            Route::get('/projects/{project}/decisions/{decision}/files/{file}/download', [DecisionController::class, 'download'])->whereNumber(['project', 'decision', 'file'])->name('projects.decisions.download');
            Route::get('/projects/{project}/contacts', [ContactController::class, 'index'])->whereNumber('project')->name('projects.contacts.index');
            Route::get('/projects/{project}/support', [SupportController::class, 'index'])->whereNumber(['project'])->name('projects.support.index');
            Route::post('/projects/{project}/support', [SupportController::class, 'store'])->whereNumber(['project'])->middleware('throttle:5,1')->name('projects.support.store');
            Route::get('/projects/{project}/support/{ticket}', [SupportController::class, 'show'])->whereNumber(['project', 'ticket'])->name('projects.support.show');
            Route::post('/projects/{project}/support/{ticket}/reply', [SupportController::class, 'reply'])->whereNumber(['project', 'ticket'])->middleware('throttle:5,1')->name('projects.support.reply');
            Route::get('/projects/{project}/support/{ticket}/attachments/{attachment}/download', [SupportController::class, 'attachment'])->whereNumber(['project', 'ticket', 'attachment'])->name('projects.support.attachment');
            Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
            Route::get('/notifications/unread-count', [NotificationController::class, 'unreadCount'])->name('notifications.unread-count');
            Route::post('/notifications/read-all', [NotificationController::class, 'readAll'])->name('notifications.read-all');
            Route::post('/notifications/{id}/read', [NotificationController::class, 'read'])->whereUuid('id')->name('notifications.read');
            Route::put('/devices/push-token', [PushTokenController::class, 'store'])->name('devices.push-token.store');
            Route::delete('/devices/push-token', [PushTokenController::class, 'destroy'])->name('devices.push-token.destroy');
            Route::get('/devices', [AuthController::class, 'devices'])->name('devices');
            Route::delete('/devices/{device}', [AuthController::class, 'revokeDevice'])->whereNumber('device')->name('devices.revoke');
        });
    });
