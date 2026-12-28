<?php

namespace App\Filament\Forms\Components;

use App\Filament\Company\Resources\Common\OfferingResource;
use App\Models\Common\Offering;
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
                ->modalDescription('Isi baris di surat ini tidak ikut berubah. Pilih ulang barangnya untuk memakai data baru.'));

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
