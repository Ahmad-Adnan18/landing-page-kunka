<?php

use App\Http\Controllers\Admin\ActivityLogController;
use App\Http\Controllers\Admin\AssistantController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\DonationProgramController;
use App\Http\Controllers\Admin\McpGuideController;
use App\Http\Controllers\Admin\MediaUploadController;
use App\Http\Controllers\Admin\PageController;
use App\Http\Controllers\Admin\PostController;
use App\Http\Controllers\Admin\ProgramController;
use App\Http\Controllers\Admin\PsbController;
use App\Http\Controllers\Admin\PwaController;
use App\Http\Controllers\Admin\SettingController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Admin\VideoController;
use App\Http\Controllers\AnalyticsController;
use App\Http\Controllers\PublicController;
use App\Http\Controllers\SitemapController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', [PublicController::class, 'home'])->name('home');
Route::get('/profil', [PublicController::class, 'profil'])->name('public.profil');
Route::get('/program', [PublicController::class, 'program'])->name('public.program');
Route::get('/psb', [PublicController::class, 'psb'])->name('public.psb');
Route::get('/donasi', [PublicController::class, 'donasi'])->name('public.donasi');
Route::get('/berita', [PublicController::class, 'beritaIndex'])->name('public.berita.index');
Route::get('/berita/{slug}', [PublicController::class, 'beritaShow'])->name('public.berita.show');
Route::get('/kontak', [PublicController::class, 'kontak'])->name('public.kontak');
Route::get('/sitemap.xml', SitemapController::class)->name('sitemap');

Route::post('analytics/track', [AnalyticsController::class, 'track'])
    ->middleware('throttle:60,1')
    ->name('analytics.track');

Route::get('/admin/manifest.webmanifest', [PwaController::class, 'manifest'])->name('admin.pwa.manifest');
Route::get('/admin/sw.js', [PwaController::class, 'serviceWorker'])->name('admin.pwa.sw');
Route::get('/admin/offline', [PwaController::class, 'offline'])->name('admin.pwa.offline');

Route::redirect('dashboard', '/admin')->middleware(['auth', 'active'])->name('dashboard');

Route::middleware(['auth', 'active', 'role:superadmin|editor'])
    ->prefix('admin')
    ->name('admin.')
    ->group(function () {
        Route::get('/', DashboardController::class)->name('dashboard');
        Route::get('/menu', fn () => Inertia::render('admin/Menu'))->name('menu');

        Route::middleware('permission:use_ai_assistant')->group(function () {
            Route::get('/asisten', [AssistantController::class, 'index'])->name('assistant.index');
            Route::post('/asisten/chat', [AssistantController::class, 'chat'])
                ->middleware('throttle:30,1')
                ->name('assistant.chat');
            Route::post('/asisten/dokumen', [AssistantController::class, 'extractDocument'])
                ->middleware('throttle:20,1')
                ->name('assistant.document.extract');
            Route::post('/asisten/apply', [AssistantController::class, 'apply'])->name('assistant.apply');
            Route::post('/asisten/discard', [AssistantController::class, 'discard'])->name('assistant.discard');
            Route::post('/asisten/reset', [AssistantController::class, 'reset'])->name('assistant.reset');
        });

        Route::get('/panduan-mcp', [McpGuideController::class, 'index'])->name('mcp.guide');
        Route::post('/mcp/tokens/{tokenId}/revoke', [McpGuideController::class, 'revokeToken'])->name('mcp.tokens.revoke');

        Route::post('/media/upload', [MediaUploadController::class, 'store'])
            ->middleware('permission:manage_posts|manage_pages')
            ->name('media.upload');

        Route::middleware('permission:manage_pages')->group(function () {
            Route::get('/halaman', [PageController::class, 'index'])->name('pages.index');
            Route::post('/halaman/hero', [PageController::class, 'updateHero'])->name('pages.hero.update');
            Route::post('/halaman/portal', [PageController::class, 'updatePortal'])->name('pages.portal.update');
            Route::post('/halaman/profil', [PageController::class, 'updateProfile'])->name('pages.profil.update');
        });

        Route::middleware('permission:manage_programs')->group(function () {
            Route::get('/program', [ProgramController::class, 'index'])->name('programs.index');
            Route::post('/program', [ProgramController::class, 'store'])->name('programs.store');
            Route::put('/program/{program}', [ProgramController::class, 'update'])->name('programs.update');
            Route::delete('/program/{program}', [ProgramController::class, 'destroy'])->name('programs.destroy');
            Route::post('/program/jadwal', [ProgramController::class, 'storeSchedule'])->name('programs.schedules.store');
            Route::put('/program/jadwal/{schedule}', [ProgramController::class, 'updateSchedule'])->name('programs.schedules.update');
            Route::delete('/program/jadwal/{schedule}', [ProgramController::class, 'destroySchedule'])->name('programs.schedules.destroy');
        });

        Route::middleware('permission:manage_psb')->group(function () {
            Route::get('/psb', [PsbController::class, 'index'])->name('psb.index');
            Route::post('/psb/periode', [PsbController::class, 'storePeriod'])->name('psb.periods.store');
            Route::post('/psb/periode/{period}', [PsbController::class, 'updatePeriod'])->name('psb.periods.update');
            Route::delete('/psb/periode/{period}', [PsbController::class, 'destroyPeriod'])->name('psb.periods.destroy');
            Route::post('/psb/faq', [PsbController::class, 'storeFaq'])->name('psb.faqs.store');
            Route::put('/psb/faq/{faq}', [PsbController::class, 'updateFaq'])->name('psb.faqs.update');
            Route::delete('/psb/faq/{faq}', [PsbController::class, 'destroyFaq'])->name('psb.faqs.destroy');
        });

        Route::middleware('permission:manage_donations')->group(function () {
            Route::get('/donasi', [DonationProgramController::class, 'index'])->name('donations.index');
            Route::post('/donasi', [DonationProgramController::class, 'store'])->name('donations.store');
            Route::post('/donasi/{donation}', [DonationProgramController::class, 'update'])->name('donations.update');
            Route::delete('/donasi/{donation}', [DonationProgramController::class, 'destroy'])->name('donations.destroy');
        });

        Route::middleware('permission:manage_posts')->group(function () {
            Route::get('/berita', [PostController::class, 'index'])->name('posts.index');
            Route::post('/berita/impor-docx', [PostController::class, 'importDocx'])->name('posts.import-docx');
            Route::get('/berita/buat', [PostController::class, 'create'])->name('posts.create');
            Route::post('/berita', [PostController::class, 'store'])->name('posts.store');
            Route::get('/berita/{post}/edit', [PostController::class, 'edit'])->name('posts.edit');
            Route::post('/berita/{post}', [PostController::class, 'update'])->name('posts.update');
            Route::delete('/berita/{post}', [PostController::class, 'destroy'])->name('posts.destroy');
        });

        Route::middleware('permission:manage_videos')->group(function () {
            Route::get('/video', [VideoController::class, 'index'])->name('videos.index');
            Route::post('/video', [VideoController::class, 'store'])->name('videos.store');
            Route::put('/video/{video}', [VideoController::class, 'update'])->name('videos.update');
            Route::delete('/video/{video}', [VideoController::class, 'destroy'])->name('videos.destroy');
        });

        Route::middleware('role:superadmin')->group(function () {
            Route::get('/pengaturan', [SettingController::class, 'edit'])->name('settings.index');
            Route::post('/pengaturan', [SettingController::class, 'update'])->name('settings.update');
            Route::post('/pengaturan/ai', [SettingController::class, 'updateAi'])->name('settings.ai.update');
            Route::post('/pengaturan/ai/test', [SettingController::class, 'testAi'])->name('settings.ai.test');
            Route::post('/pengaturan/mcp', [McpGuideController::class, 'toggle'])->name('settings.mcp.update');

            Route::get('/pengguna', [UserController::class, 'index'])->name('users.index');
            Route::post('/pengguna', [UserController::class, 'store'])->name('users.store');
            Route::put('/pengguna/{user}', [UserController::class, 'update'])->name('users.update');
            Route::delete('/pengguna/{user}', [UserController::class, 'destroy'])->name('users.destroy');

            Route::get('/log', [ActivityLogController::class, 'index'])->name('logs.index');
        });
    });

require __DIR__.'/settings.php';
require __DIR__.'/auth.php';
