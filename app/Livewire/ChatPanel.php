<?php

namespace App\Livewire;

use App\Models\Enums\ChatMessageType;
use App\Models\Legacy\ChatMessage;
use App\Support\Editor\EditorHtml;
use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Livewire\Attributes\Locked;
use Livewire\Component;

class ChatPanel extends Component
{
    public $content = '';

    #[Locked]
    public $targetType;

    #[Locked]
    public $targetId;

    public function mount($targetType, $targetId): void
    {
        $this->targetType = $targetType;
        $this->targetId = $targetId;
    }

    public function render(): Factory|View
    {
        /** @var Collection<ChatMessage> $messages */
        $messages = ChatMessage::where('target', $this->targetType)
            ->where('target_id', $this->targetId)
            // ->orderBy('timestamp', 'desc')
            ->get();

        return view('livewire.chat-panel', ['messages' => $messages]);
    }

    public function save(): void
    {

        $content = $this->validate(['content' => ['required', 'string', 'min:1']])['content'];

        ChatMessage::create([
            'text' => (new EditorHtml)->clean($content),
            'type' => ChatMessageType::PUBLIC,
            'target' => $this->targetType,
            'target_id' => $this->targetId,
            'creator' => Auth()->user()->username,
            'creator_alias' => Auth()->user()->name,
            'timestamp' => now(),
        ]);

        $this->content = '';
    }
}
