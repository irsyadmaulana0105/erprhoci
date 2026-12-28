<?php

namespace App\Models\Rochi;

use App\Concerns\Blamable;
use App\Concerns\CompanyOwned;
use App\Concerns\HasLetterNumber;
use App\Enums\Rochi\DeliveryNoteStatus;
use App\Models\Accounting\DocumentLineItem;
use App\Models\Accounting\Estimate;
use App\Models\Common\Client;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

class DeliveryNote extends Model
{
    use Blamable;
    use CompanyOwned;
    use HasLetterNumber;

    protected $fillable = [
        'company_id', 'client_id', 'estimate_id', 'project_id', 'number', 'date', 'status', 'recipient_name',
        'recipient_phone', 'department', 'client_po_number', 'shipping_method', 'address', 'driver_name', 'vehicle_number', 'notes', 'letter', 'sent_at', 'received_at',
        'received_by', 'created_by', 'updated_by',
    ];

    protected $attributes = [
        'status' => 'draft',
    ];

    protected $casts = [
        'date' => 'date',
        'letter' => 'array',
        'status' => DeliveryNoteStatus::class,
        'sent_at' => 'datetime',
        'received_at' => 'datetime',
    ];

    public static function numberPrefix(): string
    {
        return 'SJ';
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function estimate(): BelongsTo
    {
        return $this->belongsTo(Estimate::class);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(DeliveryNoteItem::class)->orderBy('sort');
    }

    public function isEditable(): bool
    {
        return $this->status === DeliveryNoteStatus::Draft;
    }

    public function markAsSent(): void
    {
        $this->update(['status' => DeliveryNoteStatus::Sent, 'sent_at' => now()]);
    }

    public function markAsReceived(string $receivedBy): void
    {
        $this->update([
            'status' => DeliveryNoteStatus::Received,
            'received_at' => now(),
            'received_by' => $receivedBy,
        ]);
    }

    public static function addressFor(?Client $client): array
    {
        $address = $client?->shippingAddress ?? $client?->billingAddress;

        return [
            'recipient_name' => $address?->recipient ?? $client?->name,
            'recipient_phone' => $address?->phone,
            'address' => $address ? implode("\n", $address->address_string) : null,
        ];
    }

    public static function createFromEstimate(Estimate $estimate): self
    {
        return DB::transaction(static function () use ($estimate) {
            $note = self::create([
                'company_id' => $estimate->company_id,
                'client_id' => $estimate->client_id,
                'estimate_id' => $estimate->id,
                'project_id' => Project::query()->where('estimate_id', $estimate->id)->value('id'),
                'date' => company_today(),
                ...self::addressFor($estimate->client),
            ]);

            $estimate->lineItems()->with('offering')->get()
                ->each(static fn (DocumentLineItem $line, int $index) => $note->items()->create([
                    'offering_id' => $line->offering_id,
                    'description' => mb_substr($line->letterText()['name'] ?: 'Barang', 0, 255),
                    'quantity' => $line->quantity,
                    'unit' => $line->unit ?? $line->offering?->unit,
                    'sort' => $index + 1,
                ]));

            return $note;
        });
    }
}
