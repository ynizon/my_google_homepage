<?php

use App\Http\Controllers\ProfileController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "web" middleware group. Make something great!
|
*/

Route::get('/', function () {
    return view('welcome');
});

/*
Route::get('/dashboard', function () {
})->middleware(['auth', 'verified'])->name('dashboard');
*/

Route::middleware('auth')->group(function () {
    Route::get('/dashboard', 'Controller@dashboard')->name("dashboard");
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

require __DIR__.'/auth.php';

Route::get('/', 'Controller@root');
Route::get('/main', 'Controller@main');
Route::post('/fb', 'Controller@fb');
Route::get('/connect.php', 'Controller@connect');
Route::get('/privacy.php', 'Controller@privacy');
Route::get('/goGoogle', 'Controller@goGoogle');
Route::post('/changeAlbum', 'Controller@changeAlbum');
Route::get('/refresh', 'Controller@refresh');
Route::get('/refreshEmails', 'Controller@refreshEmails');
Route::post('/removeAll', 'Controller@removeAll');
Route::get('/tos.php', 'Controller@tos');
// Utilise par la page pour savoir si le serveur repond (mode hors ligne)
Route::get('/ping', fn () => response()->noContent()->header('Cache-Control', 'no-store'));
Route::get('/picture', 'Controller@picture');
Route::get('/player', 'ClockController@player');
Route::get('/clock', 'ClockController@clock');
Route::get('/clock/alarms', 'ClockController@alarms');
Route::get('/clock/events', 'ClockController@events');
Route::get('/clock/load/{id}', 'ClockController@loadAlarm');
Route::post('/clock/save', 'ClockController@saveAlarm');
Route::post('/clock/delete', 'ClockController@deleteAlarm');
