<?php

namespace App\Filament\Forms\Components;

use App\Filament\Company\Resources\Purchases\VendorResource;
use App\Models\Common\Vendor;
use Filament\Forms\Components\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Form;
use Filament\Support\Enums\MaxWidth;
use Illuminate\Support\Facades\DB;

class CreateVendorSelect extends Select
{
    protected function setUp(): void
    {
        parent::setUp();

        $this
            ->searchable()
            ->preload()
            ->createOptionForm(fn (Form $form) => $this->createVendorForm($form))
            ->createOptionAction(fn (Action $action) => $this->createVendorAction($action))
            ->editOptionForm(fn (Form $form) => $this->createVendorForm($form))
            ->editOptionAction(fn (Action $action) => $action
                ->label('Ubah data pemasok')
                ->tooltip('Ubah data pemasok')
                ->slideOver()
                ->modalWidth(MaxWidth::ThreeExtraLarge)
                ->modalHeading('Ubah data pemasok')
                ->modalDescription('Perubahan dipakai juga di surat lain yang memakai pemasok ini.')
                ->authorize(fn () => auth()->user()->can('update', $this->getSelectedRecord() ?? Vendor::class)));

        $this->relationship('vendor', 'name');

        $this->createOptionUsing(static function (array $data) {
            return DB::transaction(static function () use ($data) {
                $vendor = Vendor::createWithRelations($data);

                return $vendor->getKey();
            });
        });

        $this->updateOptionUsing(static function (array $data, Form $form) {
            DB::transaction(static fn () => $form->getRecord()?->updateWithRelations($data));
        });
    }

    protected function createVendorForm(Form $form): Form
    {
        return VendorResource::form($form);
    }

    protected function createVendorAction(Action $action): Action
    {
        return $action
            ->label('Tambah pemasok')
            ->slideOver()
            ->modalWidth(MaxWidth::ThreeExtraLarge)
            ->modalHeading('Tambah pemasok');
    }
}
