<?php

use App\Http\Controllers\Mobile\AlertsController;
use App\Http\Controllers\Mobile\AuthController;
use App\Http\Controllers\Mobile\CrmController;
use App\Http\Controllers\Mobile\WorkspaceController;
use App\Http\Middleware\AuthenticateMobile;
use App\Http\Middleware\MobileIdempotency;
use Illuminate\Support\Facades\Route;

Route::prefix('mobile/v1')->group(function () {
    Route::post('login', [AuthController::class, 'login'])->middleware('throttle:5,1');
    Route::post('forgot-password', [WorkspaceController::class, 'forgot'])->middleware('throttle:3,1');
    Route::middleware([AuthenticateMobile::class, 'throttle:120,1', MobileIdempotency::class])->group(function () {
        Route::get('admin/directory', [\App\Http\Controllers\Mobile\AdminController::class, 'directory']);
        Route::post('admin/employees', [\App\Http\Controllers\Mobile\AdminController::class, 'createEmployee']);
        Route::patch('admin/employees/{employee}', [\App\Http\Controllers\Mobile\AdminController::class, 'updateEmployee']);
        Route::delete('admin/employees/{employee}', [\App\Http\Controllers\Mobile\AdminController::class, 'deleteEmployee']);
        Route::post('admin/teams', [\App\Http\Controllers\Mobile\AdminController::class, 'createTeam']);
        Route::patch('admin/teams/{team}', [\App\Http\Controllers\Mobile\AdminController::class, 'updateTeam']);
        Route::get('admin/integrations', [\App\Http\Controllers\Mobile\AdminController::class, 'integrations']);
        Route::patch('profile', [WorkspaceController::class, 'profile']);
        Route::get('call-reports', [\App\Http\Controllers\CallReportController::class, 'report']);
        Route::post('leads/{id}/calls', [\App\Http\Controllers\CallReportController::class, 'start']);
        Route::patch('leads/{id}/calls/{clientId}', [\App\Http\Controllers\CallReportController::class, 'complete']);
        Route::get('reports', [WorkspaceController::class, 'reports']);
        Route::get('bookings', [WorkspaceController::class, 'bookings']);
        Route::get('customers', [WorkspaceController::class, 'customers']);
        Route::get('projects/{id}', [WorkspaceController::class, 'project']);
        Route::get('team', [WorkspaceController::class, 'team']);
        Route::get('target', [WorkspaceController::class, 'target']);
        Route::put('targets', [WorkspaceController::class, 'setTarget']);
        Route::get('leads/{id}/activities', [WorkspaceController::class, 'timeline']);
        Route::patch('leads/{id}', [WorkspaceController::class, 'edit']);
        Route::post('leads/{id}/assign', [WorkspaceController::class, 'assign']);
        Route::get('me', [AuthController::class, 'me']);
        Route::post('logout', [AuthController::class, 'logout']);
        Route::put('device', [AuthController::class, 'device']);
        Route::get('dashboard', [CrmController::class, 'dashboard']);
        Route::get('assignees', [CrmController::class, 'assignees']);
        Route::post('leads', [CrmController::class, 'createLead']);
        Route::get('leads', [CrmController::class, 'leads']);
        Route::get('leads/{id}', [CrmController::class, 'lead']);
        Route::post('leads/{id}/notes', [CrmController::class, 'note']);
        Route::patch('leads/{id}/status', [CrmController::class, 'status']);
        Route::get('followups', [CrmController::class, 'followups']);
        Route::post('followups', [CrmController::class, 'schedule']);
        Route::patch('followups/{id}', [CrmController::class, 'task']);
        Route::get('projects', [CrmController::class, 'projects']);
        Route::post('visits', [CrmController::class, 'scheduleVisit']);
        Route::get('visits', [CrmController::class, 'visits']);
        Route::patch('visits/{id}', [CrmController::class, 'visit']);
        Route::get('notifications', [AlertsController::class, 'notifications']);
        Route::post('notifications/{id}/read', [AlertsController::class, 'read']);
        Route::post('announcements', [AlertsController::class, 'announce']);
        Route::get('reminders', [AlertsController::class, 'reminders']);
        Route::post('reminders/ack', [AlertsController::class, 'ack']);
    });
});
