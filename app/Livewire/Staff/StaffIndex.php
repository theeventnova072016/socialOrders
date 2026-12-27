<?php

namespace App\Livewire\Staff;

use App\Exceptions\DomainException;
use App\Services\StaffInvitationService;
use App\Support\CurrentBusiness;
use Illuminate\View\View;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.app')]
class StaffIndex extends Component
{
    public string $email = '';

    public string $role = 'order_manager';

    public ?string $invitationUrl = null;

    public function mount(): void
    {
        abort_unless((int) app(CurrentBusiness::class)->require()->owner_id === (int) auth()->id(), 403);
    }

    public function invite(StaffInvitationService $staff): void
    {
        $this->validate(['email' => ['required', 'email', 'max:255'], 'role' => ['required', 'in:manager,order_manager,inventory_manager,viewer']]);
        try {
            $token = $staff->invite(mb_strtolower($this->email), $this->role, auth()->user());
            $this->invitationUrl = route('staff.invitations.accept', ['token' => $token]);
            $this->email = '';
            session()->flash('status', 'Invitation created. Copy the link and send it to the invited person.');
        } catch (DomainException $exception) {
            $this->addError('email', $exception->getMessage());
        }
    }

    public function changeRole(int $userId, string $role, StaffInvitationService $staff): void
    {
        $member = app(CurrentBusiness::class)->require()->members()->whereKey($userId)->firstOrFail();
        try {
            $staff->changeRole($member, $role, auth()->user());
            session()->flash('status', 'Staff role updated.');
        } catch (DomainException $exception) {
            $this->addError('staff', $exception->getMessage());
        }
    }

    public function toggleActive(int $userId, StaffInvitationService $staff): void
    {
        $member = app(CurrentBusiness::class)->require()->members()->whereKey($userId)->firstOrFail();
        try {
            $staff->setActive($member, ! (bool) $member->pivot->is_active, auth()->user());
            session()->flash('status', 'Staff access updated.');
        } catch (DomainException $exception) {
            $this->addError('staff', $exception->getMessage());
        }
    }

    public function render(): View
    {
        return view('livewire.staff.staff-index', ['members' => app(CurrentBusiness::class)->require()->members()->orderBy('users.name')->get()]);
    }
}
