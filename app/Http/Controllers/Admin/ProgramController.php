<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\DailySchedule;
use App\Models\Program;
use App\Support\ValidationRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Manages educational programs/jenjang and both general & per-program daily schedules.
 */
class ProgramController extends Controller
{
    public function index(): Response
    {
        $programs = Program::query()
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        $schedules = DailySchedule::query()
            ->with('program:id,name,level')
            ->orderBy('program_id')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        return Inertia::render('admin/Programs', [
            'programs' => $programs,
            'schedules' => $schedules,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $this->validateProgram($request);
        Program::query()->create($validated);

        return back()->with('success', 'Program pendidikan berhasil ditambahkan.');
    }

    public function update(Request $request, Program $program): RedirectResponse
    {
        $validated = $this->validateProgram($request);
        $program->update($validated);

        return back()->with('success', 'Program pendidikan berhasil diperbarui.');
    }

    public function destroy(Program $program): RedirectResponse
    {
        $program->delete();

        return back()->with('success', 'Program pendidikan berhasil dihapus.');
    }

    public function storeSchedule(Request $request): RedirectResponse
    {
        $validated = $this->validateSchedule($request);
        DailySchedule::query()->create($validated);

        return back()->with('success', 'Jadwal harian berhasil ditambahkan.');
    }

    public function updateSchedule(Request $request, DailySchedule $schedule): RedirectResponse
    {
        $validated = $this->validateSchedule($request);
        $schedule->update($validated);

        return back()->with('success', 'Jadwal harian berhasil diperbarui.');
    }

    public function destroySchedule(DailySchedule $schedule): RedirectResponse
    {
        $schedule->delete();

        return back()->with('success', 'Jadwal harian berhasil dihapus.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validateProgram(Request $request): array
    {
        return $request->validate(
            [
                'name' => ['required', 'string', 'max:120'],
                'level' => ['required', 'string', 'max:80'],
                'description' => ['nullable', 'string', 'max:3000'],
                'daily_activities' => ['nullable', 'string', 'max:3000'],
                'sort_order' => ['required', 'integer', 'min:0', 'max:9999'],
                'is_active' => ['required', 'boolean'],
            ],
            ValidationRules::messages(),
            ValidationRules::attributes(),
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function validateSchedule(Request $request): array
    {
        return $request->validate(
            [
                'program_id' => ['nullable', 'integer', 'exists:programs,id'],
                'time_range' => ['required', 'string', 'max:50'],
                'activity' => ['required', 'string', 'max:150'],
                'description' => ['nullable', 'string', 'max:500'],
                'sort_order' => ['required', 'integer', 'min:0', 'max:9999'],
            ],
            ValidationRules::messages(),
            ValidationRules::attributes(),
        );
    }
}
