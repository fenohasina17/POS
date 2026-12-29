<?php

namespace App\Events;

use App\Models\CompanyRestaurant;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class TerminalDataReceived implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public readonly string $terminalId,
        public readonly string $restaurantId,
        public readonly string $resource,
        public readonly int    $recordsInserted,
    ) {}

    public function broadcastOn(): array
    {
        $companyId = CompanyRestaurant::whereKey($this->restaurantId)->value('company_id');

        return array_values(array_filter([
            new PrivateChannel('central-dashboard'),
            $companyId ? new PrivateChannel("company.{$companyId}") : null,
        ]));
    }

    public function broadcastAs(): string
    {
        return 'terminal.data';
    }

    public function broadcastWith(): array
    {
        return [
            'terminal_id'      => $this->terminalId,
            'restaurant_id'    => $this->restaurantId,
            'resource'         => $this->resource,
            'records_inserted' => $this->recordsInserted,
            'at'               => now()->toIso8601String(),
        ];
    }
}
