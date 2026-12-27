<?php

namespace App\Livewire;

use App\Services\DashboardService;
use App\Support\BusinessPermissions;
use App\Support\CurrentBusiness;
use Illuminate\View\View;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.app')]
class Dashboard extends Component
{
    public ?string $from = null;

    public ?string $to = null;

    public function mount(): void
    {
        if (app(CurrentBusiness::class)->get()) {
            abort_unless(app(BusinessPermissions::class)->allows(auth()->user(), 'reports.view'), 403);
        }
    }

    public function render(DashboardService $dashboard): View
    {
        $this->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);

        return view('livewire.dashboard', [
            'metrics' => $dashboard->metrics($this->from, $this->to),
        ]);
    }
}
