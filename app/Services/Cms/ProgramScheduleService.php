<?php

namespace App\Services\Cms;

use App\Models\DailySchedule;
use App\Models\Program;

/**
 * Shared business logic for educational programs and daily schedules.
 */
class ProgramScheduleService
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function createProgram(array $data): Program
    {
        return Program::query()->create($data);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateProgram(Program $program, array $data): Program
    {
        $program->update($data);

        return $program->fresh() ?? $program;
    }

    public function deleteProgram(Program $program): void
    {
        $program->delete();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function createSchedule(array $data): DailySchedule
    {
        return DailySchedule::query()->create($data);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateSchedule(DailySchedule $schedule, array $data): DailySchedule
    {
        $schedule->update($data);

        return $schedule->fresh() ?? $schedule;
    }

    public function deleteSchedule(DailySchedule $schedule): void
    {
        $schedule->delete();
    }
}
