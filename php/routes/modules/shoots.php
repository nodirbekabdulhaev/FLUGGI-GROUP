<?php

use App\Http\Controllers\Shoots\ShootController;
use Illuminate\Support\Facades\Route;

// Календарь внешних съёмок: доступ — CEO, проект-менеджеры, SMM и видеографы (проверка в App\Services\Shoots\ShootAccess)
$uuid = '[0-9a-fA-F-]{36}';
Route::get('/shoots', [ShootController::class, 'index'])->middleware('auth.only')->name('shoots');
Route::get('/shoots/day', [ShootController::class, 'day'])->middleware('auth.only')->name('shoots.day');
Route::post('/shoots', [ShootController::class, 'store'])->middleware('auth.only')->name('shoots.store');
Route::get('/shoots/equipment', [ShootController::class, 'equipment'])->middleware('auth.only')->name('shoots.equipment');
Route::post('/shoots/equipment', [ShootController::class, 'saveEquipment'])->middleware('auth.only')->name('shoots.equipment.store');
Route::put('/shoots/equipment/{id}', [ShootController::class, 'saveEquipment'])->where('id', $uuid)->middleware('auth.only')->name('shoots.equipment.update');
Route::delete('/shoots/equipment/{id}', [ShootController::class, 'deleteEquipment'])->where('id', $uuid)->middleware('auth.only')->name('shoots.equipment.destroy');
Route::post('/shoots/{id}/decide', [ShootController::class, 'decide'])->where('id', $uuid)->middleware('auth.only')->name('shoots.decide');
Route::post('/shoots/{id}/cancel', [ShootController::class, 'cancel'])->where('id', $uuid)->middleware('auth.only')->name('shoots.cancel');
