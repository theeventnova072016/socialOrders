<?php

namespace App\Livewire\Inbox;

use App\Services\InboxService;
use App\Support\BusinessPermissions;
use App\Support\CurrentBusiness;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.app')]
class InboxIndex extends Component
{
    public string $search = '';

    public string $status = 'open';

    public ?int $selectedId = null;

    public string $note = '';

    public function mount(BusinessPermissions $permissions): void
    {
        abort_unless($permissions->allows(auth()->user(), 'inbox.view'), 403);
    }

    public function select(int $id, InboxService $inbox): void
    {
        $this->selectedId = $id;
        $inbox->messages($id);
    }

    public function addNote(InboxService $inbox, BusinessPermissions $permissions): void
    {
        abort_unless($permissions->allows(auth()->user(), 'inbox.manage'), 403);
        $this->validate(['note' => ['required', 'string', 'max:5000']]);
        $inbox->addNote((int) $this->selectedId, auth()->id(), $this->note);
        $this->note = '';
    }

    public function setStatus(string $status, InboxService $inbox, BusinessPermissions $permissions): void
    {
        abort_unless($permissions->allows(auth()->user(), 'inbox.manage'), 403);
        $inbox->setStatus((int) $this->selectedId, $status);
    }

    public function createOrderDraft(InboxService $inbox, BusinessPermissions $permissions)
    {
        abort_unless($permissions->allows(auth()->user(), 'orders.create'), 403);
        $text = $inbox->draftText((int) $this->selectedId);
        abort_if($text === '', 422, 'This conversation has no inbound text to review.');
        session()->put('phase3_message_draft', $text);

        return redirect()->route('orders.from-message');
    }

    public function render(InboxService $inbox): View
    {
        $businessId = app(CurrentBusiness::class)->require()->id;
        $conversations = $inbox->conversations($this->search, $this->status);
        $selected = $this->selectedId ? $conversations->firstWhere('id', $this->selectedId) : null;
        if ($this->selectedId && ! $selected) {
            $selected = DB::table('conversations')->where('business_id', $businessId)->where('id', $this->selectedId)->first();
        }

        return view('livewire.inbox.inbox-index', [
            'conversations' => $conversations,
            'selected' => $selected,
            'messages' => $selected ? $inbox->messages((int) $selected->id) : collect(),
            'notes' => $selected ? $inbox->notes((int) $selected->id) : collect(),
            'connectionCount' => DB::table('integration_connections')->where('business_id', $businessId)->where('provider', 'whatsapp_cloud_api')->where('status', 'connected')->count(),
        ]);
    }
}
