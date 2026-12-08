<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\DailySchedule;
use App\Models\Program;
use App\Services\Cms\ProgramScheduleService;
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
    public function __construct(private readonly ProgramScheduleService $programService) {}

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
        $this->programService->createProgram($this->validateProgram($request));

        return back()->with('success', 'Program pendidikan berhasil ditambahkan.');
    }

    public function update(Request $request, Program $program): RedirectResponse
    {
        $this->programService->updateProgram($program, $this->validateProgram($request));

        return back()->with('success', 'Program pendidikan berhasil diperbarui.');
    }

    public function destroy(Program $program): RedirectResponse
    {
        $this->programService->deleteProgram($program);

        return back()->with('success', 'Program pendidikan berhasil dihapus.');
    }

    public function storeSchedule(Request $request): RedirectResponse
    {
        $this->programService->createSchedule($this->validateSchedule($request));

        return back()->with('success', 'Jadwal harian berhasil ditambahkan.');
    }

    public function updateSchedule(Request $request, DailySchedule $schedule): RedirectResponse
    {
        $this->programService->updateSchedule($schedule, $this->validateSchedule($request));

        return back()->with('success', 'Jadwal harian berhasil diperbarui.');
    }

    public function destroySchedule(DailySchedule $schedule): RedirectResponse
    {
        $this->programService->deleteSchedule($schedule);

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
