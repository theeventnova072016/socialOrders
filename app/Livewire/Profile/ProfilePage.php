<?php

namespace App\Livewire\Profile;

use Illuminate\View\View;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.app')]
class ProfilePage extends Component
{
    public function render(): View
    {
        return view('livewire.profile.profile-page');
    }
}
