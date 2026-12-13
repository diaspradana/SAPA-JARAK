<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\PublicApplicationController;
use App\Http\Controllers\Api\KasunController;
use App\Http\Controllers\Api\DesaController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\DocumentController;
use App\Http\Controllers\Api\AdminController;
use App\Http\Controllers\Api\ForwardTargetController;
use App\Http\Controllers\Api\SurveyCriterionController;
use App\Http\Controllers\Api\DocumentRequirementController;

/*
|--------------------------------------------------------------------------
| API Routes for SAPA-JARAK
|--------------------------------------------------------------------------
*/

// Warga (Citizen) Authenticated Routes - Portal Mandiri Warga Masyarakat
Route::prefix('warga')->middleware(['auth:sanctum', 'token.lifetime'])->group(function () {
    Route::get('/applications', [PublicApplicationController::class, 'myApplications'])
        ->middleware('role:public');
    Route::get('/notifications', [PublicApplicationController::class, 'myNotifications'])
        ->middleware('role:public');
    Route::post('/phone/otp/request', [PublicApplicationController::class, 'requestWargaPhoneOtp'])
        ->middleware(['role:public', 'throttle:public-otp-request']);
    Route::post('/phone/verify', [PublicApplicationController::class, 'verifyWargaPhone'])
        ->middleware(['role:public', 'throttle:warga-phone-verify']);
    Route::post('/pengaduan', [PublicApplicationController::class, 'submitPengaduan']);
    Route::put('/profile', [PublicApplicationController::class, 'updateProfile']);
});

// Public Routes (Masyarakat / Pelapor) - Bebas Akses Tanpa Autentikasi
Route::prefix('public')->group(function () {
    Route::get('/hamlets', [PublicApplicationController::class, 'hamlets']);
    Route::get('/form-config', [PublicApplicationController::class, 'formConfig']);
    Route::post('/otp/request', [PublicApplicationController::class, 'requestOtp'])
        ->middleware('throttle:public-otp-request');
    Route::post('/applications', [PublicApplicationController::class, 'submit'])
        ->middleware('throttle:public-submit');
    Route::get('/applications/track/{ticket}', [PublicApplicationController::class, 'track'])
        ->middleware('throttle:public-track');
});

// Auth Routes (Login Resmi & Demo Switcher)
Route::prefix('auth')->group(function () {
    Route::get('/admin-registration-status', [AuthController::class, 'adminRegistrationStatus'])
        ->middleware('throttle:public-track');
    Route::post('/register', [AuthController::class, 'register'])
        ->middleware('throttle:auth-register');
    Route::post('/register-staff', [AuthController::class, 'registerStaff'])
        ->middleware('throttle:staff-register');
    Route::post('/login', [AuthController::class, 'login'])
        ->middleware('throttle:auth-login');
    Route::get('/demo-accounts', [AuthController::class, 'demoAccounts'])
        ->middleware('throttle:public-track');

    Route::middleware(['auth:sanctum', 'token.lifetime'])->group(function () {
        Route::get('/me', [AuthController::class, 'me']);
        Route::post('/logout', [AuthController::class, 'logout']);
        Route::post('/logout-all', [AuthController::class, 'logoutAll']);
        Route::put('/password', [AuthController::class, 'updatePassword']);
    });
});

// Kasun (Surveyor & Verifikator Wilayah) - Dilindungi Sanctum & Peran Kasun
Route::prefix('kasun')->middleware(['auth:sanctum', 'token.lifetime', 'role:kasun'])->group(function () {
    Route::get('/queue', [KasunController::class, 'queue']);
    Route::get('/reports/export', [KasunController::class, 'export']);
    Route::get('/survey-criteria', [KasunController::class, 'surveyCriteria']);
    Route::get('/applications/{id}', [KasunController::class, 'showApplication']);
    Route::put('/applications/{id}/schedule', [KasunController::class, 'updateSchedule']);
    Route::post('/applications/{id}/survey', [KasunController::class, 'submitSurvey']);
    Route::post('/applications/{id}/complete-data', [KasunController::class, 'completeData']);
    Route::get('/documents/{id}', [DocumentController::class, 'downloadForKasun']);
});

// Pemerintah Desa (Kasi Kesra, Sekdes, Kades, Admin) - Dilindungi Sanctum & Peran Desa
Route::prefix('desa')->middleware(['auth:sanctum', 'token.lifetime', 'role:admin', 'throttle:admin-sensitive'])->group(function () {
    Route::get('/dashboard', [DesaController::class, 'dashboard']);
    Route::get('/applications/{id}', [DesaController::class, 'showApplication']);
    Route::get('/applications/{id}/package.pdf', [DesaController::class, 'packagePdf']);
    Route::post('/applications/{id}/verify', [DesaController::class, 'verify']);
    Route::post('/applications/{id}/forward', [DesaController::class, 'forward']);
    Route::post('/applications/{id}/forwardings/{forwarding}/resend-email', [DesaController::class, 'resendForwardingEmail']);
    Route::post('/applications/{id}/dinas-status', [DesaController::class, 'updateDinasStatus']);
    Route::get('/reports/beneficiaries/export', [DesaController::class, 'exportBeneficiaries']);
    Route::get('/reports/recap', [DesaController::class, 'recap']);
    Route::get('/documents/{id}', [DocumentController::class, 'downloadForDesa']);

    Route::get('/forward-targets', [ForwardTargetController::class, 'index']);
    Route::post('/forward-targets', [ForwardTargetController::class, 'store']);
    Route::get('/forward-targets/{id}', [ForwardTargetController::class, 'show']);
    Route::put('/forward-targets/{id}', [ForwardTargetController::class, 'update']);
    Route::delete('/forward-targets/{id}', [ForwardTargetController::class, 'destroy']);

    Route::get('/survey-criteria', [SurveyCriterionController::class, 'index']);
    Route::post('/survey-criteria', [SurveyCriterionController::class, 'store']);
    Route::post('/survey-criteria/reorder', [SurveyCriterionController::class, 'reorder']);
    Route::get('/survey-criteria/{id}', [SurveyCriterionController::class, 'show']);
    Route::put('/survey-criteria/{id}', [SurveyCriterionController::class, 'update']);
    Route::delete('/survey-criteria/{id}', [SurveyCriterionController::class, 'destroy']);

    Route::get('/document-requirements', [DocumentRequirementController::class, 'index']);
    Route::post('/document-requirements', [DocumentRequirementController::class, 'store']);
    Route::post('/document-requirements/bulk', [DocumentRequirementController::class, 'bulk']);
    Route::get('/document-requirements/{id}', [DocumentRequirementController::class, 'show']);
    Route::put('/document-requirements/{id}', [DocumentRequirementController::class, 'update']);
    Route::delete('/document-requirements/{id}', [DocumentRequirementController::class, 'destroy']);
});

Route::delete('/documents/{id}', [DocumentController::class, 'destroy'])
    ->middleware(['auth:sanctum', 'token.lifetime']);

// Admin & System Management (Manajemen Aparatur, Wilayah Dusun, Pengaturan & Audit Log - PRD Seksi 21)
Route::prefix('admin')->middleware(['auth:sanctum', 'token.lifetime', 'role:admin', 'throttle:admin-sensitive'])->group(function () {
    // Ringkasan Sistem & Telemetri
    Route::get('/overview', [AdminController::class, 'overview']);

    // Scoped account management for Kasun, citizen, and administrator accounts
    Route::get('/managed-accounts/{category}', [AdminController::class, 'managedAccounts']);
    Route::post('/managed-accounts/{category}', [AdminController::class, 'createManagedAccount']);
    Route::put('/managed-accounts/{category}/{id}', [AdminController::class, 'updateManagedAccount']);
    Route::delete('/managed-accounts/{category}/{id}', [AdminController::class, 'deleteManagedAccount']);

    // Manajemen Aparatur Desa (Users)
    Route::get('/users', [AdminController::class, 'users']);
    Route::post('/users', [AdminController::class, 'createUser']);
    Route::get('/users/{id}', [AdminController::class, 'showUser']);
    Route::put('/users/{id}', [AdminController::class, 'updateUser']);
    Route::delete('/users/{id}', [AdminController::class, 'deleteUser']);

    // Manajemen Wilayah Dusun (Hamlets)
    Route::get('/hamlets', [AdminController::class, 'hamlets']);
    Route::post('/hamlets', [AdminController::class, 'createHamlet']);
    Route::get('/hamlets/{id}', [AdminController::class, 'showHamlet']);
    Route::put('/hamlets/{id}', [AdminController::class, 'updateHamlet']);
    Route::delete('/hamlets/{id}', [AdminController::class, 'deleteHamlet']);

    // Pengaturan sistem
    Route::get('/invitation-code', [AdminController::class, 'invitationCode']);
    Route::post('/invitation-code/regenerate', [AdminController::class, 'regenerateInvitationCode'])
        ->middleware('throttle:admin-invitation-issue');
    Route::get('/settings', [AdminController::class, 'settings']);
    Route::put('/settings', [AdminController::class, 'updateSettings']);
    Route::get('/settings/{key}', [AdminController::class, 'getSettingByKey']);
    Route::put('/settings/{key}', [AdminController::class, 'updateSettingByKey']);

    // Pengawasan Log Jejak Audit (Audit Log Viewer - FR-020)
    Route::get('/audit-logs', [AdminController::class, 'auditLogs']);
    Route::get('/audit-logs/{id}', [AdminController::class, 'showAuditLog']);
});
