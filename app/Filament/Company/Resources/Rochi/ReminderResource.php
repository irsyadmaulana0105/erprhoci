<?php

namespace App\Filament\Company\Resources\Rochi;

use App\Enums\Rochi\PortalApp;
use App\Filament\Company\Resources\Rochi\ReminderResource\Pages;
use App\Models\Rochi\Reminder;
use App\Models\User;
use App\Services\CompanySettingsService;
use App\Services\Rochi\AppAccess;
use Filament\Facades\Filament;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

class ReminderResource extends Resource
{
    protected static ?string $model = Reminder::class;

    protected static ?string $slug = 'pengingat';

    protected static ?string $modelLabel = 'pengingat';

    protected static ?string $pluralModelLabel = 'Pengingat';

    protected static ?string $navigationIcon = 'heroicon-o-bell-alert';

    protected static ?string $navigationLabel = 'Pengingat';

    protected static ?string $recordTitleAttribute = 'title';

    public static function form(Form $form): Form
    {
        $company = Filament::getTenant();
        $members = $company->allUsers()
            ->filter(static fn (User $user) => AppAccess::matches(AppAccess::appsFor($user, $company), [PortalApp::Documents, PortalApp::Projects]))
            ->pluck('name', 'id');

        return $form->columns(2)->schema([
            Forms\Components\TextInput::make('title')->label('Yang perlu diingat')->required()->maxLength(255)->columnSpanFull(),
            Forms\Components\DateTimePicker::make('remind_at')
                ->label('Ingatkan pada')
                ->seconds(false)
                ->timezone(CompanySettingsService::getDefaultTimezone())
                ->required(),
            Forms\Components\Select::make('user_id')
                ->label('Untuk')
                ->options($members)
                ->in($members->keys()->all())
                ->placeholder('Semua pengguna'),
            Forms\Components\Textarea::make('notes')->label('Catatan')->rows(3)->maxLength(2000)->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('remind_at')
            ->columns([
                Tables\Columns\TextColumn::make('title')->label('Pengingat')->description(static fn (Reminder $record) => $record->notes)->searchable()->wrap()->weight('medium'),
                Tables\Columns\TextColumn::make('remind_at')
                    ->label('Waktu')
                    ->dateTime('j M Y, H:i', CompanySettingsService::getDefaultTimezone())
                    ->sortable()
                    ->color(static fn (Reminder $record) => ! $record->done_at && $record->remind_at->isPast() ? 'danger' : null),
                Tables\Columns\TextColumn::make('user.name')->label('Untuk')->placeholder('Semua pengguna'),
                Tables\Columns\TextColumn::make('done_at')->label('Selesai')->date('j M Y')->placeholder('Belum'),
            ])
            ->filters([
                Tables\Filters\TernaryFilter::make('done_at')
                    ->label('Status')
                    ->nullable()
                    ->placeholder('Semua')
                    ->trueLabel('Sudah selesai')
                    ->falseLabel('Belum selesai')
                    ->default(false),
            ])
            ->actions([
                Tables\Actions\Action::make('markAsDone')
                    ->label('Selesai')
                    ->visible(static fn (Reminder $record) => $record->done_at === null)
                    ->action(static fn (Reminder $record) => $record->update(['done_at' => now()])),
                Tables\Actions\EditAction::make(),
                Tables\Actions\DeleteAction::make(),
            ])
            ->emptyStateHeading('Tidak ada pengingat')
            ->emptyStateDescription('Penawaran, PO, surat jalan, dan tugas proyek sudah diingatkan otomatis. Tambahkan di sini untuk hal lain.');
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageReminders::route('/'),
        ];
    }
}
