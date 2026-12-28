<?php

namespace App\Filament\Forms\Components;

use App\Filament\Company\Resources\Sales\ClientResource;
use App\Models\Common\Client;
use Filament\Forms\Components\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Form;
use Filament\Support\Enums\MaxWidth;
use Illuminate\Support\Facades\DB;

class CreateClientSelect extends Select
{
    protected function setUp(): void
    {
        parent::setUp();

        $this
            ->searchable()
            ->preload()
            ->createOptionForm(fn (Form $form) => $this->createClientForm($form))
            ->createOptionAction(fn (Action $action) => $this->createClientAction($action))
            ->editOptionForm(fn (Form $form) => $this->createClientForm($form))
            ->editOptionAction(fn (Action $action) => $action
                ->label('Ubah data klien')
                ->tooltip('Ubah data klien')
                ->slideOver()
                ->modalWidth(MaxWidth::ThreeExtraLarge)
                ->modalHeading('Ubah data klien')
                ->modalDescription('Perubahan dipakai juga di surat lain yang memakai klien ini.')
                ->authorize(fn () => auth()->user()->can('update', $this->getSelectedRecord() ?? Client::class)));

        $this->relationship('client', 'name');

        $this->createOptionUsing(static function (array $data) {
            return DB::transaction(static function () use ($data) {
                $client = Client::createWithRelations($data);

                return $client->getKey();
            });
        });

        $this->updateOptionUsing(static function (array $data, Form $form) {
            DB::transaction(static fn () => $form->getRecord()?->updateWithRelations($data));
        });
    }

    protected function createClientForm(Form $form): Form
    {
        return ClientResource::form($form);
    }

    protected function createClientAction(Action $action): Action
    {
        return $action
            ->label('Tambah klien')
            ->slideOver()
            ->modalWidth(MaxWidth::ThreeExtraLarge)
            ->modalHeading('Tambah klien');
    }
}
