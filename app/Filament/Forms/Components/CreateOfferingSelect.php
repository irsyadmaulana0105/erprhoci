<?php

namespace App\Filament\Forms\Components;

use App\Filament\Company\Resources\Common\OfferingResource;
use App\Models\Common\Offering;
use Filament\Actions\StaticAction;
use Filament\Forms\Components\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Support\Enums\MaxWidth;

class CreateOfferingSelect extends Select
{
    protected bool $isPurchasable = true;

    protected bool $isSellable = true;

    public function purchasable(bool $condition = true): static
    {
        $this->isPurchasable = $condition;
        $this->isSellable = false;

        return $this;
    }

    public function sellable(bool $condition = true): static
    {
        $this->isSellable = $condition;
        $this->isPurchasable = false;

        return $this;
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this
            ->searchable()
            ->preload()
            ->createOptionForm(fn (Form $form) => $this->createOfferingForm($form))
            ->createOptionAction(fn (Action $action) => $this->createOfferingAction($action))
            ->editOptionForm(fn (Form $form) => $this->createOfferingForm($form))
            ->editOptionAction(fn (Action $action) => $action
                ->label('Ubah di katalog')
                ->tooltip('Ubah di katalog')
                ->slideOver()
                ->modalWidth(MaxWidth::ThreeExtraLarge)
                ->modalHeading('Ubah barang atau jasa di katalog')
                ->modalDescription('Isi baris di surat ini tidak ikut berubah. Pilih ulang barangnya untuk memakai data baru.'))
            ->suffixAction(Action::make('deleteOffering')
                ->label('Hapus dari katalog')
                ->tooltip('Hapus dari katalog')
                ->icon('heroicon-m-trash')
                // Abu-abu supaya tidak tertukar dengan tombol hapus baris.
                ->color('gray')
                ->modalIconColor('danger')
                ->modalSubmitAction(static fn (StaticAction $action) => $action->color('danger'))
                ->visible(static fn (self $component): bool => filled($component->getState()) && ! $component->isDisabled())
                ->requiresConfirmation()
                ->modalHeading(static fn (self $component) => "Hapus {$component->getSelectedRecord()?->name} dari katalog?")
                ->modalDescription('Pilihan ini hilang dari dropdown. Tulisan di baris ini dan di surat lain tetap ada.')
                ->modalSubmitActionLabel('Hapus dari katalog')
                ->successNotificationTitle('Dihapus dari katalog')
                ->action(static function (self $component, Action $action): void {
                    $offering = $component->getSelectedRecord();
                    $offering?->delete();
                    $component->forgetOffering($offering?->getKey());
                    $action->success();
                }));

        $this->relationship(
            name: fn () => $this->isPurchasable() && ! $this->isSellable() ? 'purchasableOffering' : ($this->isSellable() && ! $this->isPurchasable() ? 'sellableOffering' : 'offering'),
            titleAttribute: 'name'
        );

        $this->createOptionUsing(function (array $data, Form $form) {
            if ($this->isSellableAndPurchasable()) {
                $attributes = array_flip($data['attributes'] ?? []);

                $data['sellable'] = isset($attributes['Sellable']);
                $data['purchasable'] = isset($attributes['Purchasable']);
            } else {
                $data['sellable'] = $this->isSellable;
                $data['purchasable'] = $this->isPurchasable;
            }

            unset($data['attributes']);

            $offering = Offering::create($data);

            $form->model($offering)->saveRelationships();

            return $offering->getKey();
        });

        $this->fillEditOptionActionFormUsing(static function (self $component): ?array {
            $offering = $component->getSelectedRecord();

            return $offering ? [
                ...$offering->attributesToArray(),
                'attributes' => array_values(array_filter([$offering->sellable ? 'Sellable' : null, $offering->purchasable ? 'Purchasable' : null])),
            ] : null;
        });

        $this->updateOptionUsing(function (array $data, Form $form) {
            if ($this->isSellableAndPurchasable()) {
                $data['sellable'] = in_array('Sellable', $data['attributes'] ?? [], true);
                $data['purchasable'] = in_array('Purchasable', $data['attributes'] ?? [], true);
            }

            unset($data['attributes']);

            $form->getRecord()?->update($data);
            $form->saveRelationships();
        });
    }

    /**
     * Baris lain di formulir yang memakai barang yang sama ikut dilepas, supaya masih bisa disimpan.
     */
    protected function forgetOffering(?int $id): void
    {
        $livewire = $this->getLivewire();

        foreach (['lineItems', 'items'] as $list) {
            foreach (data_get($livewire, "data.{$list}") ?? [] as $key => $row) {
                if ((int) ($row['offering_id'] ?? 0) === $id) {
                    data_set($livewire, "data.{$list}.{$key}.offering_id", null);
                }
            }
        }
    }

    protected function createOfferingForm(Form $form): Form
    {
        return $form->schema([
            OfferingResource::getGeneralSection($this->isSellableAndPurchasable()),
            OfferingResource::getSellableSection()->visible(
                fn (Get $get) => $this->isSellableAndPurchasable()
                    ? in_array('Sellable', $get('attributes') ?? [])
                    : $this->isSellable()
            ),
            OfferingResource::getPurchasableSection()->visible(
                fn (Get $get) => $this->isSellableAndPurchasable()
                    ? in_array('Purchasable', $get('attributes') ?? [])
                    : $this->isPurchasable()
            ),
        ]);
    }

    protected function createOfferingAction(Action $action): Action
    {
        return $action
            ->label('Tambah barang atau jasa')
            ->slideOver()
            ->modalWidth(MaxWidth::ThreeExtraLarge)
            ->modalHeading('Tambah barang atau jasa');
    }

    public function isSellable(): bool
    {
        return $this->isSellable;
    }

    public function isPurchasable(): bool
    {
        return $this->isPurchasable;
    }

    public function isSellableAndPurchasable(): bool
    {
        return $this->isSellable && $this->isPurchasable;
    }
}
