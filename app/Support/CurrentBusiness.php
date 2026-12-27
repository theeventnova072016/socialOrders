<?php

namespace App\Support;

use App\Models\Business;
use Illuminate\Support\Facades\Auth;

class CurrentBusiness
{
    private ?Business $business = null;

    public function set(?Business $business): void
    {
        $this->business = $business;
    }

    public function get(): ?Business
    {
        if ($this->business === null && Auth::user() !== null) {
            $user = Auth::user();
            $this->business = $user->businesses()->wherePivot('is_active', true)->first()
                ?? $user->businesses()->where('businesses.owner_id', $user->id)->first();
        }

        return $this->business;
    }

    public function id(): ?int
    {
        return $this->get()?->id;
    }

    public function require(): Business
    {
        $business = $this->get();

        if ($business === null) {
            abort(403, 'No business is associated with this account.');
        }

        return $business;
    }
}
