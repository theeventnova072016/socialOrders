<?php

namespace App\Livewire\Platform;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.app')]
class PlansIndex extends Component
{
    public ?int $editingPlanId = null;

    public string $name = '';

    public string $description = '';

    public string $monthlyPrice = '0.00';

    public string $yearlyPrice = '0.00';

    public string $maximumStaff = '0';

    public string $maximumProducts = '0';

    public string $monthlyOrderLimit = '0';

    public string $maximumChannels = '0';

    public string $storageLimitMb = '0';

    public string $features = '';

    public bool $isActive = true;

    public function edit(int $planId): void
    {
        $this->assertAdmin();
        $plan = DB::table('subscription_plans')->where('id', $planId)->first();
        abort_unless($plan, 404);
        $entitlements = json_decode($plan->entitlements ?: '{}', true) ?: [];
        $limits = $entitlements['limits'] ?? [];
        $this->editingPlanId = (int) $plan->id;
        $this->name = $plan->name;
        $this->description = $plan->description ?? '';
        $this->monthlyPrice = (string) $plan->monthly_price;
        $this->yearlyPrice = (string) $plan->yearly_price;
        $this->maximumStaff = (string) ($limits['staff'] ?? 0);
        $this->maximumProducts = (string) ($limits['products'] ?? 0);
        $this->monthlyOrderLimit = (string) ($limits['orders_per_month'] ?? 0);
        $this->maximumChannels = (string) ($limits['channels'] ?? 0);
        $this->storageLimitMb = (string) ($limits['storage_mb'] ?? 0);
        $this->features = implode(', ', $entitlements['features'] ?? []);
        $this->isActive = (bool) $plan->is_active;
    }

    public function save(): void
    {
        $this->assertAdmin();
        $data = $this->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('subscription_plans', 'name')->ignore($this->editingPlanId)],
            'description' => ['nullable', 'string', 'max:1000'],
            'monthlyPrice' => ['required', 'decimal:0,2', 'min:0'],
            'yearlyPrice' => ['required', 'decimal:0,2', 'min:0'],
            'maximumStaff' => ['required', 'integer', 'min:0'],
            'maximumProducts' => ['required', 'integer', 'min:0'],
            'monthlyOrderLimit' => ['required', 'integer', 'min:0'],
            'maximumChannels' => ['required', 'integer', 'min:0'],
            'storageLimitMb' => ['required', 'integer', 'min:0'],
            'features' => ['nullable', 'string', 'max:2000'],
            'isActive' => ['required', 'boolean'],
        ]);
        $entitlements = [
            'limits' => [
                'staff' => (int) $data['maximumStaff'], 'products' => (int) $data['maximumProducts'],
                'orders_per_month' => (int) $data['monthlyOrderLimit'], 'channels' => (int) $data['maximumChannels'],
                'storage_mb' => (int) $data['storageLimitMb'],
            ],
            'features' => array_values(array_filter(array_map('trim', explode(',', $data['features'] ?? '')))),
        ];
        $values = [
            'name' => trim($data['name']), 'description' => trim($data['description'] ?? '') ?: null,
            'monthly_price' => $data['monthlyPrice'], 'yearly_price' => $data['yearlyPrice'],
            'entitlements' => json_encode($entitlements), 'is_active' => $data['isActive'], 'updated_at' => now(),
        ];

        if ($this->editingPlanId) {
            DB::table('subscription_plans')->where('id', $this->editingPlanId)->update($values);
            $planId = $this->editingPlanId;
            $action = 'subscription_plan.updated';
        } else {
            $values['created_at'] = now();
            $planId = DB::table('subscription_plans')->insertGetId($values);
            $action = 'subscription_plan.created';
        }
        DB::table('platform_admin_activity_logs')->insert([
            'user_id' => auth()->id(), 'action' => $action, 'subject_type' => 'subscription_plan',
            'subject_id' => $planId, 'safe_metadata' => json_encode(['name' => $data['name'], 'is_active' => $data['isActive']]), 'created_at' => now(),
        ]);
        $this->resetForm();
        session()->flash('status', 'Subscription plan saved.');
    }

    public function toggleActive(int $planId): void
    {
        $this->assertAdmin();
        $plan = DB::table('subscription_plans')->where('id', $planId)->first();
        abort_unless($plan, 404);
        $active = ! (bool) $plan->is_active;
        DB::table('subscription_plans')->where('id', $planId)->update(['is_active' => $active, 'updated_at' => now()]);
        DB::table('platform_admin_activity_logs')->insert([
            'user_id' => auth()->id(), 'action' => $active ? 'subscription_plan.activated' : 'subscription_plan.deactivated',
            'subject_type' => 'subscription_plan', 'subject_id' => $planId, 'created_at' => now(),
        ]);
    }

    public function resetForm(): void
    {
        $this->reset('editingPlanId', 'name', 'description', 'features');
        $this->monthlyPrice = '0.00';
        $this->yearlyPrice = '0.00';
        $this->maximumStaff = '0';
        $this->maximumProducts = '0';
        $this->monthlyOrderLimit = '0';
        $this->maximumChannels = '0';
        $this->storageLimitMb = '0';
        $this->isActive = true;
    }

    public function render(): View
    {
        $this->assertAdmin();
        return view('livewire.platform.plans-index', [
            'plans' => DB::table('subscription_plans')->orderBy('monthly_price')->orderBy('name')->get(),
        ]);
    }

    private function assertAdmin(): void
    {
        abort_unless(DB::table('platform_admins')->where('user_id', auth()->id())->exists(), 403);
    }
}
