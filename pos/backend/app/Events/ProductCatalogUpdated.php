<?php

namespace App\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class ProductCatalogUpdated implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public array $created;
    public array $updated;
    public array $removed;

    public function __construct(array $created, array $updated, array $removed = [])
    {
        $this->created = $created;
        $this->updated = $updated;
        $this->removed = $removed;
    }

    public function broadcastOn(): Channel
    {
        return new Channel('catalog');
    }
}
