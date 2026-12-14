<?php

use App\Http\Controllers\InvitationController;
use App\Http\Middleware\VerifyInvitationLink;
use Illuminate\Support\Facades\Route;

Route::middleware('kampilo.web')->group(function (): void {
    Route::get('/organisations/{organisation}/invitations', [InvitationController::class, 'index'])->whereUuid('organisation')->name('invitations.index');
    Route::post('/organisations/{organisation}/invitations', [InvitationController::class, 'store'])->whereUuid('organisation')->middleware('kampilo.mfa')->name('invitations.store');
    Route::delete('/organisations/{organisation}/invitations/{invitation}', [InvitationController::class, 'destroy'])->whereUuid(['organisation', 'invitation'])->middleware('kampilo.mfa')->name('invitations.destroy');
});
Route::middleware('kampilo.api')->withoutMiddleware('web')->group(function (): void {
    Route::get('/api/v1/organisations/{organisation}/invitations', [InvitationController::class, 'index'])->whereUuid('organisation')->name('api.invitations.index');
    Route::post('/api/v1/organisations/{organisation}/invitations', [InvitationController::class, 'store'])->whereUuid('organisation')->middleware('kampilo.mfa')->name('api.invitations.store');
    Route::delete('/api/v1/organisations/{organisation}/invitations/{invitation}', [InvitationController::class, 'destroy'])->whereUuid(['organisation', 'invitation'])->middleware('kampilo.mfa')->name('api.invitations.destroy');
});
Route::middleware(['auth', 'identity.ready', VerifyInvitationLink::class])->group(function (): void {
    Route::get('/invitations/{invitation}/accept', [InvitationController::class, 'showAcceptance'])->whereUuid('invitation')->name('invitations.accept');
    Route::post('/invitations/{invitation}/accept', [InvitationController::class, 'accept'])->whereUuid('invitation')->name('invitations.accept.store');
});
