<?php

namespace App\Livewire\Staff;

use App\Exceptions\DomainException;
use App\Services\StaffInvitationService;
use Illuminate\View\View;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.app')]
class AcceptInvitation extends Component
{
    public string $token;

    public function mount(string $token): void
    {
        $this->token = $token;
    }

    public function accept(StaffInvitationService $staff): mixed
    {
        try {
            $business = $staff->accept($this->token, auth()->user());

            return redirect()->route('dashboard')->with('status', 'You joined '.$business->name.'.');
        } catch (DomainException $exception) {
            $this->addError('invitation', $exception->getMessage());

            return null;
        }
    }

    public function render(): View
    {
        return view('livewire.staff.accept-invitation');
    }
}
