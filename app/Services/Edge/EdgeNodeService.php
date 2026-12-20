<?php

namespace App\Services\Edge;

use App\Models\AuditEvent;
use App\Models\EdgeDevice;
use App\Models\EdgeInbox;
use App\Models\EdgeNode;
use App\Models\EdgeOutbox;
use App\Models\EdgeSyncReceipt;
use App\Models\RegisteredDevice;
use App\Models\User;
use App\Services\Device\DeviceServiceInterface;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class EdgeNodeService
{
    public function __construct(
        private DeviceServiceInterface $devices,
        private EdgeCatalogService $catalog,
    ) {}

    public function provision(int $outletId): EdgeNode
    {
        $existing = EdgeNode::query()->where('outlet_id', $outletId)->first();
        if ($existing !== null) {
            return $existing;
        }

        $node = EdgeNode::query()->create([
            'outlet_id' => $outletId,
            'uuid' => (string) Str::uuid(),
            'status' => 'online',
            'max_offline_hours' => EdgeNode::MAX_OFFLINE_HOURS,
            'next_seq' => 1,
        ]);
        $this->catalog->refresh($node);

        return $node;
    }

    /**
     * @param  list<string>  $permissions
     */
    public function attachDevice(EdgeNode $node, string $name, string $kind, string $token, array $permissions, ?\DateTimeInterface $expiresAt = null): EdgeDevice
    {
        $registered = $this->devices->register($name, $node->outlet_id, $kind);
        $hash = hash('sha256', $token);

        return EdgeDevice::query()->create([
            'outlet_id' => $node->outlet_id,
            'edge_node_id' => $node->id,
            'registered_device_id' => $registered['device']->id,
            'uuid' => (string) Str::uuid(),
            'token_hash' => $hash,
            'permissions' => $permissions,
            'permission_expires_at' => $expiresAt,
        ]);
    }

    public function authorize(EdgeNode $node, string $token): EdgeDevice
    {
        $device = EdgeDevice::query()
            ->where('edge_node_id', $node->id)
            ->where('token_hash', hash('sha256', $token))
            ->first();

        if ($device === null || ! $device->isUsable()) {
            throw ValidationException::withMessages([
                'device' => 'Device is missing, revoked, or permission has expired.',
            ]);
        }

        if (! $node->isOffline()) {
            $cloud = RegisteredDevice::query()->find($device->registered_device_id);
            if ($cloud === null || ! $cloud->isActive()) {
                $device->forceFill(['revoked_at' => now()])->save();
                throw ValidationException::withMessages(['device' => 'Cloud revoked this device.']);
            }
        }

        $device->forceFill(['last_authorized_at' => now()])->save();

        return $device;
    }

    public function disconnect(EdgeNode $node): EdgeNode
    {
        $node->forceFill([
            'status' => 'offline',
            'disconnected_at' => $node->disconnected_at ?? now(),
        ])->save();

        return $node->fresh() ?? $node;
    }

    public function reconnect(EdgeNode $node): EdgeNode
    {
        $node->forceFill([
            'status' => 'online',
            'disconnected_at' => null,
        ])->save();

        return $node->fresh() ?? $node;
    }

    public function revokeDevice(EdgeDevice $device, ?User $actor = null): EdgeDevice
    {
        $registered = RegisteredDevice::query()->find($device->registered_device_id);
        if ($registered !== null) {
            $this->devices->revoke($registered);
        }
        $device->forceFill(['revoked_at' => now()])->save();

        if ($actor !== null) {
            AuditEvent::query()->create([
                'actor_type' => User::class,
                'actor_id' => $actor->getKey(),
                'action' => 'edge.device.revoked',
                'subject_type' => EdgeDevice::class,
                'subject_id' => $device->getKey(),
                'payload' => [],
            ]);
        }

        return $device->fresh() ?? $device;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function enqueueInbox(EdgeNode $node, string $kind, array $payload, ?string $messageId = null): EdgeInbox
    {
        return EdgeInbox::query()->create([
            'edge_node_id' => $node->id,
            'message_id' => $messageId ?? (string) Str::uuid(),
            'kind' => $kind,
            'payload' => $payload,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function dashboard(EdgeNode $node): array
    {
        return [
            'status' => $node->fresh()?->status,
            'offline_hours' => $node->offlineHours(),
            'accepts_offline_sales' => $node->acceptsOfflineSales(),
            'pending_outbox' => EdgeOutbox::query()->where('edge_node_id', $node->id)->where('status', 'pending')->count(),
            'acked' => EdgeOutbox::query()->where('edge_node_id', $node->id)->where('status', 'acked')->count(),
            'receipts' => EdgeSyncReceipt::query()->where('edge_node_id', $node->id)->count(),
            'applied' => EdgeSyncReceipt::query()->where('edge_node_id', $node->id)->where('result', 'applied')->count(),
            'duplicates' => EdgeSyncReceipt::query()->where('edge_node_id', $node->id)->where('result', 'duplicate')->count(),
            'conflicts' => EdgeSyncReceipt::query()->where('edge_node_id', $node->id)->where('result', 'conflict')->count(),
            'rejected' => EdgeSyncReceipt::query()->where('edge_node_id', $node->id)->where('result', 'rejected')->count(),
            'catalog_version' => $this->catalog->current($node)?->version,
        ];
    }
}
