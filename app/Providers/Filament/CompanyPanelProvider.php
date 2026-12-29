<?php

namespace App\Providers\Filament;

use App\Actions\FilamentCompanies\AddCompanyEmployee;
use App\Actions\FilamentCompanies\CreateConnectedAccount;
use App\Actions\FilamentCompanies\CreateNewUser;
use App\Actions\FilamentCompanies\CreateUserFromProvider;
use App\Actions\FilamentCompanies\DeleteCompany;
use App\Actions\FilamentCompanies\DeleteUser;
use App\Actions\FilamentCompanies\HandleInvalidState;
use App\Actions\FilamentCompanies\InviteCompanyEmployee;
use App\Actions\FilamentCompanies\RemoveCompanyEmployee;
use App\Actions\FilamentCompanies\ResolveSocialiteUser;
use App\Actions\FilamentCompanies\SetUserPassword;
use App\Actions\FilamentCompanies\UpdateCompanyName;
use App\Actions\FilamentCompanies\UpdateConnectedAccount;
use App\Actions\FilamentCompanies\UpdateUserPassword;
use App\Actions\FilamentCompanies\UpdateUserProfileInformation;
use App\Enums\Rochi\PortalApp;
use App\Filament\Company\Clusters\Settings;
use App\Filament\Company\Pages\Accounting\AccountChart;
use App\Filament\Company\Pages\CreateCompany;
use App\Filament\Company\Pages\ManageCompany;
use App\Filament\Company\Pages\Reports;
use App\Filament\Company\Pages\Rochi\AttendanceHistory;
use App\Filament\Company\Pages\Rochi\AttendanceRecap;
use App\Filament\Company\Pages\Rochi\CompanyProfilePage;
use App\Filament\Company\Pages\Rochi\EmailSettings;
use App\Filament\Company\Pages\Rochi\EmployeeAttendance;
use App\Filament\Company\Pages\Rochi\EmployeeHome;
use App\Filament\Company\Pages\Rochi\EmployeePage;
use App\Filament\Company\Pages\Rochi\EmployeeProfile;
use App\Filament\Company\Pages\Rochi\EmployeeSettings;
use App\Filament\Company\Pages\Rochi\Holidays;
use App\Filament\Company\Pages\Rochi\IdentityCard;
use App\Filament\Company\Pages\Rochi\InternAttendance;
use App\Filament\Company\Pages\Rochi\LeaveApprovals;
use App\Filament\Company\Pages\Rochi\LeaveRequests;
use App\Filament\Company\Pages\Rochi\MonthlyRecap;
use App\Filament\Company\Pages\Rochi\MyTasks;
use App\Filament\Company\Pages\Rochi\Overview;
use App\Filament\Company\Pages\Rochi\Reimbursements;
use App\Filament\Company\Pages\Rochi\TeamTasks;
use App\Filament\Company\Pages\Rochi\Users;
use App\Filament\Company\Pages\Rochi\WorkCertificates;
use App\Filament\Company\Pages\Rochi\WorkPlaces;
use App\Filament\Company\Pages\Service\ConnectedAccount;
use App\Filament\Company\Pages\Service\LiveCurrency;
use App\Filament\Company\Resources\Accounting\TransactionResource;
use App\Filament\Company\Resources\Banking\AccountResource;
use App\Filament\Company\Resources\Common\OfferingResource;
use App\Filament\Company\Resources\Purchases\BillResource;
use App\Filament\Company\Resources\Purchases\VendorResource;
use App\Filament\Company\Resources\Rochi\CashEntryResource;
use App\Filament\Company\Resources\Rochi\DeliveryNoteResource;
use App\Filament\Company\Resources\Rochi\ProjectResource;
use App\Filament\Company\Resources\Rochi\PurchaseOrderResource;
use App\Filament\Company\Resources\Rochi\ReminderResource;
use App\Filament\Company\Resources\Sales\ClientResource;
use App\Filament\Company\Resources\Sales\EstimateResource;
use App\Filament\Company\Resources\Sales\InvoiceResource;
use App\Filament\Company\Resources\Sales\RecurringInvoiceResource;
use App\Filament\Components\PanelShiftDropdown;
use App\Filament\Pages\Auth\Login;
use App\Filament\User\Clusters\Account;
use App\Http\Middleware\ConfigureCurrentCompany;
use App\Http\Middleware\EnsureAppAccess;
use App\Http\Middleware\EnsureOwnPassword;
use App\Livewire\UpdatePassword;
use App\Livewire\UpdateProfileInformation;
use App\Models\Company;
use App\Services\CompanySettingsService;
use App\Services\Rochi\AppAccess;
use App\Support\FilamentComponentConfigurator;
use App\Support\PortalTheme;
use Exception;
use Filament\Actions;
use Filament\FontProviders\LocalFontProvider;
use Filament\Forms;
use Filament\Forms\Components\Select;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Infolist;
use Filament\Navigation\NavigationBuilder;
use Filament\Navigation\NavigationGroup;
use Filament\Navigation\NavigationItem;
use Filament\Pages;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Enums\MaxWidth;
use Filament\Tables;
use Filament\View\PanelsRenderHook;
use Filament\Widgets;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use Wallo\FilamentCompanies\Actions\GenerateRedirectForProvider;
use Wallo\FilamentCompanies\FilamentCompanies;

class CompanyPanelProvider extends PanelProvider
{
    /**
     * @throws Exception
     */
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('company')
            ->path('company')
            ->login(Login::class)
            ->tenantMenu(false)
            ->plugins([
                FilamentCompanies::make()
                    ->userPanel('user')
                    ->switchCurrentCompany()
                    ->updateProfileInformation(component: UpdateProfileInformation::class)
                    ->updatePasswords(component: UpdatePassword::class)
                    ->setPasswords()
                    ->manageBrowserSessions()
                    ->profilePhotos()
                    ->api()
                    ->companies()
                    ->notifications()
                    ->modals(),
                PanelShiftDropdown::make()
                    ->logoutItem()
                    ->companySettings()
                    ->navigation(function (NavigationBuilder $builder): NavigationBuilder {
                        return $builder
                            ->items(Account::getNavigationItems());
                    }),
            ])
            ->colors([
                ...PortalTheme::colors(),
            ])
            ->navigation(fn (NavigationBuilder $builder): NavigationBuilder => $this->portalNavigation($builder))
            ->globalSearch(false)
            ->renderHook(PanelsRenderHook::SIDEBAR_NAV_START, static fn () => view('filament.company.rochi.sidebar-close'))
            ->renderHook(PanelsRenderHook::SIDEBAR_FOOTER, static fn () => view('filament.company.rochi.sidebar-footer'))
            ->renderHook(PanelsRenderHook::BODY_END, static fn () => view('filament.company.rochi.employee-nav'))
            ->renderHook(PanelsRenderHook::HEAD_END, static fn () => view('filament.company.rochi.install-head'))
            ->sidebarCollapsibleOnDesktop()
            ->databaseNotifications(isLazy: false)
            ->viteTheme('resources/css/filament/company/theme.css')
            ->font('Inter', url: asset('fonts/fonts.css'), provider: LocalFontProvider::class)
            ->homeUrl(static fn () => ($company = auth()->user()?->currentCompany) ? Overview::getUrl(panel: 'company', tenant: $company) : null)
            ->brandName(static fn () => PortalTheme::brandName())
            ->brandLogo(static fn () => PortalTheme::brandLogo())
            ->brandLogoHeight('2.25rem')
            ->tenant(Company::class)
            ->tenantProfile(ManageCompany::class)
            ->tenantRegistration(CreateCompany::class)
            ->discoverResources(in: app_path('Filament/Company/Resources'), for: 'App\\Filament\\Company\\Resources')
            ->discoverPages(in: app_path('Filament/Company/Pages'), for: 'App\\Filament\\Company\\Pages')
            ->discoverClusters(in: app_path('Filament/Company/Clusters'), for: 'App\\Filament\\Company\\Clusters')
            ->pages([
                // Pages\Dashboard::class,
            ])
            ->authGuard('web')
            ->discoverWidgets(in: app_path('Filament/Company/Widgets'), for: 'App\\Filament\\Company\\Widgets')
            ->widgets([
                // Widgets\AccountWidget::class,
                // Widgets\FilamentInfoWidget::class,
            ])
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                VerifyCsrfToken::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->tenantMiddleware([
                ConfigureCurrentCompany::class,
                EnsureOwnPassword::class,
                EnsureAppAccess::class,
            ], isPersistent: true)
            ->authMiddleware([
                Authenticate::class,
            ]);
    }

    /**
     * Tiap aplikasi punya menunya sendiri. Di luar aplikasi hanya tampil menu portal.
     */
    protected function portalNavigation(NavigationBuilder $builder): NavigationBuilder
    {
        $apps = AppAccess::appsForRoute(request()->route());

        return $builder
            ->items(match ($apps) {
                [PortalApp::Documents] => [],
                [PortalApp::Projects] => [...ProjectResource::getNavigationItems(), ...ReminderResource::getNavigationItems()],
                [PortalApp::Attendance] => self::menuOf(...[
                    EmployeeHome::class,
                    ...($this->isSuperadmin() ? [] : [AttendanceHistory::class]),
                    MyTasks::class,
                    LeaveRequests::class,
                    Reimbursements::class,
                    IdentityCard::class,
                    WorkCertificates::class,
                    EmployeeProfile::class,
                ]),
                [PortalApp::Cash] => CashEntryResource::getNavigationItems(),
                default => [
                    ...Overview::getNavigationItems(),
                    ...(AppAccess::allows(PortalApp::Documents, PortalApp::Projects) ? ReminderResource::getNavigationItems() : []),
                    ...(Users::canAccess() ? [...Users::getNavigationItems(), ...CompanyProfilePage::getNavigationItems(), ...EmailSettings::getNavigationItems()] : []),
                ],
            })
            ->groups(match (true) {
                $apps === [PortalApp::Documents] => $this->documentNavigation(),
                $apps === [PortalApp::Attendance] && EmployeeAttendance::canAccess() => [
                    NavigationGroup::make('Kelola tim')->items(self::menuOf(TeamTasks::class, LeaveApprovals::class, EmployeeAttendance::class, InternAttendance::class, MonthlyRecap::class)),
                    ...(WorkPlaces::canAccess() ? [NavigationGroup::make('Aturan absen')->items(self::menuOf(WorkPlaces::class, Holidays::class, EmployeeSettings::class))] : []),
                ],
                default => [],
            });
    }

    /**
     * Superadmin mengatur absen dan tidak wajib absen, jadi menunya tidak memuat absen pribadi.
     */
    private function isSuperadmin(): bool
    {
        $company = filament()->getTenant();

        return $company instanceof Company && auth()->user()->ownsCompany($company);
    }

    /**
     * Halaman yang tidak boleh dibuka atau fiturnya dimatikan tidak ikut tampil.
     *
     * @param  class-string<EmployeePage>|class-string<WorkPlaces>|class-string<AttendanceRecap>  ...$pages
     * @return array<NavigationItem>
     */
    private static function menuOf(string ...$pages): array
    {
        return array_merge(...array_map(static fn (string $page) => $page::canAccess() ? $page::getNavigationItems() : [], $pages));
    }

    /**
     * @return array<NavigationGroup>
     */
    protected function documentNavigation(): array
    {
        return [
            NavigationGroup::make('Penjualan')
                ->icon('heroicon-o-document-text')
                ->items([
                    ...EstimateResource::getNavigationItems(),
                    ...DeliveryNoteResource::getNavigationItems(),
                    ...ClientResource::getNavigationItems(),
                ]),
            NavigationGroup::make('Pembelian')
                ->icon('heroicon-o-shopping-cart')
                ->items([
                    ...PurchaseOrderResource::getNavigationItems(),
                    ...VendorResource::getNavigationItems(),
                ]),
            ...(config('portal.show_accounting_menu') ? $this->accountingNavigation() : []),
            NavigationGroup::make('Pengaturan')
                ->icon('heroicon-o-cog-6-tooth')
                ->items(Settings::getNavigationItems()),
        ];
    }

    /**
     * @return array<NavigationGroup>
     */
    protected function accountingNavigation(): array
    {
        return [
            NavigationGroup::make('Keuangan')
                ->icon('heroicon-o-currency-dollar')
                ->items([
                    ...Reports::getNavigationItems(),
                    ...InvoiceResource::getNavigationItems(),
                    ...RecurringInvoiceResource::getNavigationItems(),
                    ...BillResource::getNavigationItems(),
                    ...OfferingResource::getNavigationItems(),
                    ...AccountChart::getNavigationItems(),
                    ...TransactionResource::getNavigationItems(),
                    ...AccountResource::getNavigationItems(),
                    ...ConnectedAccount::getNavigationItems(),
                    ...LiveCurrency::getNavigationItems(),
                ]),
        ];
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configurePermissions();
        $this->configureDefaults();

        FilamentCompanies::createUsersUsing(CreateNewUser::class);
        FilamentCompanies::updateUserProfileInformationUsing(UpdateUserProfileInformation::class);
        FilamentCompanies::updateUserPasswordsUsing(UpdateUserPassword::class);

        FilamentCompanies::createCompaniesUsing(CreateCompany::class);
        FilamentCompanies::updateCompanyNamesUsing(UpdateCompanyName::class);
        FilamentCompanies::addCompanyEmployeesUsing(AddCompanyEmployee::class);
        FilamentCompanies::inviteCompanyEmployeesUsing(InviteCompanyEmployee::class);
        FilamentCompanies::removeCompanyEmployeesUsing(RemoveCompanyEmployee::class);
        FilamentCompanies::deleteCompaniesUsing(DeleteCompany::class);
        FilamentCompanies::deleteUsersUsing(DeleteUser::class);

        FilamentCompanies::resolvesSocialiteUsersUsing(ResolveSocialiteUser::class);
        FilamentCompanies::createUsersFromProviderUsing(CreateUserFromProvider::class);
        FilamentCompanies::createConnectedAccountsUsing(CreateConnectedAccount::class);
        FilamentCompanies::updateConnectedAccountsUsing(UpdateConnectedAccount::class);
        FilamentCompanies::setUserPasswordsUsing(SetUserPassword::class);
        FilamentCompanies::handlesInvalidStateUsing(HandleInvalidState::class);
        FilamentCompanies::generatesProvidersRedirectsUsing(GenerateRedirectForProvider::class);
    }

    /**
     * Configure the roles and permissions that are available within the application.
     */
    protected function configurePermissions(): void
    {
        FilamentCompanies::defaultApiTokenPermissions(['read']);

        FilamentCompanies::role('admin', 'Administrator', [
            'create',
            'read',
            'update',
            'delete',
        ])->description('Administrator users can perform any action.');

        FilamentCompanies::role('editor', 'Editor', [
            'read',
            'create',
            'update',
        ])->description('Editor users have the ability to read, create, and update.');
    }

    /**
     * Configure the default settings for Filament.
     */
    protected function configureDefaults(): void
    {
        $this->configureSelect();

        Forms\Components\FileUpload::configureUsing(function (Forms\Components\FileUpload $component): void {
            $component
                ->hidden(is_demo_environment());
        });

        Actions\CreateAction::configureUsing(static fn (Actions\CreateAction $action) => FilamentComponentConfigurator::configureActionModals($action));
        Actions\EditAction::configureUsing(static fn (Actions\EditAction $action) => FilamentComponentConfigurator::configureActionModals($action));
        Actions\DeleteAction::configureUsing(static fn (Actions\DeleteAction $action) => FilamentComponentConfigurator::configureDeleteAction($action));
        Tables\Actions\EditAction::configureUsing(static fn (Tables\Actions\EditAction $action) => FilamentComponentConfigurator::configureActionModals($action));
        Tables\Actions\CreateAction::configureUsing(static fn (Tables\Actions\CreateAction $action) => FilamentComponentConfigurator::configureActionModals($action));
        Tables\Actions\DeleteAction::configureUsing(static fn (Tables\Actions\DeleteAction $action) => FilamentComponentConfigurator::configureDeleteAction($action));
        Tables\Actions\DeleteBulkAction::configureUsing(static fn (Tables\Actions\DeleteBulkAction $action) => FilamentComponentConfigurator::configureDeleteAction($action));

        Tables\Table::configureUsing(static function (Tables\Table $table): void {
            $table::$defaultDateDisplayFormat = CompanySettingsService::getDefaultDateFormat();
            $table::$defaultTimeDisplayFormat = CompanySettingsService::getDefaultTimeFormat();
            $table::$defaultDateTimeDisplayFormat = CompanySettingsService::getDefaultDateTimeFormat();

            $table
                ->paginationPageOptions([5, 10, 25, 50, 100])
                ->filtersFormWidth(MaxWidth::Small)
                ->filtersTriggerAction(
                    fn (Tables\Actions\Action $action) => $action
                        ->button()
                        ->label('Filter')
                        ->slideOver()
                );
        });

        Infolist::configureUsing(static function (Infolist $infolist): void {
            $infolist::$defaultDateDisplayFormat = CompanySettingsService::getDefaultDateFormat();
            $infolist::$defaultTimeDisplayFormat = CompanySettingsService::getDefaultTimeFormat();
            $infolist::$defaultDateTimeDisplayFormat = CompanySettingsService::getDefaultDateTimeFormat();
        });

        Tables\Columns\TextColumn::configureUsing(function (Tables\Columns\TextColumn $column): void {
            $column->placeholder('–');
        });

        TextEntry::configureUsing(function (TextEntry $component): void {
            $component->placeholder('–');
        });

        Tables\Actions\ExportAction::configureUsing(function (Tables\Actions\ExportAction $action) {
            $action
                ->color('primary')
                ->slideOver();
        });
    }

    /**
     * Configure the default settings for the Select component.
     */
    protected function configureSelect(): void
    {
        Select::configureUsing(function (Select $select): void {
            $select
                ->native(false)
                ->selectablePlaceholder(fn (Select $component) => ! $component->isRequired());
        });
    }
}
