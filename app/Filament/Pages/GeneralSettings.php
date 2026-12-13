<?php

namespace App\Filament\Pages;

use App\Filament\Pages\Reports\CorporateTax;
use App\Filament\Pages\Support\HasReadableWidth;
use App\Filament\Support\FormGrid;
use App\Http\Controllers\Pages\GeneralsetController;
use App\Services\Ai\AiCommands;
use App\Services\Ai\AiSettings;
use App\Services\CorporateTaxService;
use App\Services\EInvoice\Connection;
use App\Services\SiteConfig;
use App\Support\ClassicUi;
use App\Support\ClosingDate;
use App\Support\EInvoiceCodes;
use App\Support\EInvoiceReceivedUi;
use App\Support\EInvoiceSettings;
use App\Support\Emirates;
use App\Support\HedgeVoucherMessage;
use App\Support\Legacy;
use App\Support\LegacyAccess;
use App\Support\PasswordPolicy;
use App\Support\PostedDocument;
use App\Support\PrintLocale;
use App\Support\TaxCodeResolver;
use App\Support\TaxProfile;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Slider;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Concerns\InteractsWithFormActions;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Image;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use UnitEnum;

/**
 * Filament replacement for generalset.php ("Settings > General"): the single
 * tbl_config row plus the logo / wide logo / Arabic wide logo / favicon / stamp
 * uploads, saved exactly like the ported GeneralsetController::store(); the closing date +
 * password (App\Support\ClosingDate) are new.
 *
 * Port-era layout: the tabs of GeneralsetController::TABS (Company, Tax, Branding & Printing,
 * Accounting, Security, AI Assistant), the same tabs, groups, labels and field order as the
 * classic /generalset, modelled on QuickBooks' "Account and settings". One Save for every tab.
 *
 * @property-read Schema $form
 */
class GeneralSettings extends Page
{
    use HasReadableWidth;
    use InteractsWithFormActions;

    protected static string|BackedEnum|null $navigationIcon = null; // group carries the icon (legacy sidebar style)

    protected static string|UnitEnum|null $navigationGroup = 'Settings';

    protected static ?string $navigationLabel = 'General';

    protected static ?string $title = 'General Settings';

    protected static ?int $navigationSort = 1;

    protected static ?string $slug = 'general-settings';

    protected string $view = 'filament.pages.general-settings';

    /** upload field => [label, tbl_config column (null = public/favicon.ico), remove action] */
    public const BRANDING = [
        'logo' => ['Logo', 'logopicid', 'removeLogo'],
        'widelogo' => ['Wide Logo', 'widelogopicid', 'removeWideLogo'],
        'arwidelogo' => ['Arabic Wide Logo', 'widelogoarpicid', 'removeArWideLogo'],
        'favicon' => ['Favicon', null, 'removeFavicon'],
        'stamp' => ['Stamp', 'stamppicid', 'removeStamp'],
    ];

    /** logo field => tbl_config column holding the picture id */
    public const LOGO_COLUMNS = [
        'logo' => 'logopicid',
        'widelogo' => 'widelogopicid',
        'arwidelogo' => 'widelogoarpicid',
        'stamp' => 'stamppicid',
    ];

    /**
     * @var array<string, mixed> | null
     */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        return LegacyAccess::allows('generalset');
    }

    public function mount(): void
    {
        $this->fillForm();
    }

    protected function fillForm(): void
    {
        $r = app(SiteConfig::class)->refresh();

        $this->form->fill([
            'company_name' => $r->company_name ?? '',
            'website' => $r->website ?? '',
            'trn' => $r->trn ?? '',
            'company_name_ar' => $r->company_name_ar ?? '',
            'company_address' => $r->company_address ?? '',
            'emirate' => Emirates::normalize($r->emirate ?? '') ?: null,
            'tax_agency_name' => $r->tax_agency_name ?? '',
            'tan' => $r->tan ?? '',
            'tax_agent_name' => $r->tax_agent_name ?? '',
            'taan' => $r->taan ?? '',
            'vat_tax_free_sales_code' => TaxCodeResolver::taxFreeSalesCode(),
            'vat_rc_purchases' => TaxCodeResolver::rcPurchases(),
            'ct_trn' => $r->ct_trn ?? '',
            'classic_ui' => ClassicUi::enabled(),
            'ct_year_start_month' => min(12, max(1, (int) ($r->ct_year_start_month ?? 1))),
            'einvoice_start_date' => PostedDocument::startDate(),
            ...EInvoiceSettings::all(), // E-invoicing W0
            // E-invoicing W3: the shop at the e-invoicing provider (App\Services\EInvoice\Connection)
            'einvoice_taxpayer_id' => Connection::taxpayerId() ?? '',
            'einvoice_grant_id' => Connection::grantId() ?? '',
            'cookie_lifetime' => (int) ($r->cookie_lifetime ?? 24),
            // FTA plan F18
            ...array_map(fn (string $name) => PasswordPolicy::setting($name), array_combine(array_keys(PasswordPolicy::SETTINGS), array_keys(PasswordPolicy::SETTINGS))),
            'exchange_rate_accuracy' => (int) ($r->exchange_rate_accuracy ?? 4),
            'weight_accuracy' => (int) ($r->weight_accuracy ?? 3),
            'amount_accuracy' => (int) ($r->amount_accuracy ?? 2),
            'vat_rate' => $r->vat_rate ?? 0,
            // The legacy form displayed $grams_per_ounce_rate / 0.27218291 = the stored grams per troy
            // ounce (not saved); the classic page shows the same (31.1035 when nothing is stored).
            'grams_per_ounce_rate' => cfg('grams_per_ounce'),
            'usd_aed_rate' => $r->usd_aed_rate ?? 3.674,
            'print_language' => PrintLocale::language(),
            'country' => PrintLocale::country(),
            'hedge_voucher_message' => (string) ($r->hedge_voucher_message ?? ''),
            'closing_date' => ClosingDate::dayMonth($r->closing_date ?? null), // stored MM-DD -> dd/mm
            'closing_password_new' => null,
            'closing_password_confirm' => null,
            'closing_password_current' => null,
            'logo' => null,
            'widelogo' => null,
            'arwidelogo' => null,
            'favicon' => null,
            'stamp' => null,
            // AI Assistant (port-era, App\Services\Ai\AiSettings)
            'ai_enabled' => AiSettings::enabled(),
            'ai_model' => AiSettings::model(),
            'ai_effort' => AiSettings::effort(),
            'ai_monthly_budget' => AiSettings::monthlyBudget(),
            'ai_user_monthly_budget' => AiSettings::userMonthlyBudget(),
            'ai_turn_budget' => AiSettings::turnBudget(),
            'ai_hide_personal' => AiSettings::hidePersonal(),
            'ai_blocked_columns' => implode(', ', AiSettings::extraBlocked()),
            'ai_policy_text' => AiSettings::policyText(),
            'ai_policy_file' => null,
            'ai_commands' => AiCommands::custom(),
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Form::make([
                    Tabs::make('Settings')
                        ->key('settings-tabs')
                        ->vertical()
                        ->persistTabInQueryString('tab')
                        ->extraAttributes(['class' => 'gs-tabs'])
                        ->tabs([
                            $this->tab('company')->icon(Heroicon::OutlinedBuildingOffice2)->schema($this->companyTab()),
                            $this->tab('tax')->icon(Heroicon::OutlinedReceiptPercent)->schema($this->taxTab()),
                            $this->tab('branding')->icon(Heroicon::OutlinedPhoto)->schema($this->brandingTab()),
                            $this->tab('accounting')->icon(Heroicon::OutlinedCalculator)->schema($this->accountingTab()),
                            $this->tab('security')->icon(Heroicon::OutlinedShieldCheck)->schema($this->securityTab()),
                            $this->tab('ai')->icon(Heroicon::OutlinedSparkles)->schema($this->aiTab()),
                        ]),
                ])
                    ->id('form')
                    ->livewireSubmitHandler('save')
                    ->footer([
                        Actions::make($this->getFormActions())->key('form-actions'),
                    ]),
            ])
            ->statePath('data');
    }

    /** One tab of GeneralsetController::TABS, badged with the number of its fields in error. */
    protected function tab(string $key): Tab
    {
        // id + key = the tab key, so ?tab=tax is the same word as the classic #tax
        return Tab::make(GeneralsetController::TABS[$key])
            ->id($key)
            ->key($key)
            ->badge(fn (): ?int => $this->tabErrorCount($key) ?: null)
            ->badgeColor('danger')
            ->badgeTooltip('Fields with an error');
    }

    /** The validation errors (data.<field>...) of the fields on a tab. */
    public function tabErrorCount(string $key): int
    {
        return count(array_filter(
            array_keys($this->getErrorBag()->messages()),
            fn (string $error): bool => str_starts_with($error, 'data.') && GeneralsetController::tabOf(substr($error, 5)) === $key,
        ));
    }

    /** @return array<mixed> */
    protected function companyTab(): array
    {
        return [
            Section::make('Company')
                ->description('The legal name and address print on tax invoices and go into the VAT return and the FTA Audit File.')
                ->gridContainer()
                ->columns(FormGrid::COLUMNS)
                ->schema([
                    TextInput::make('company_name')->label('Company Name')->required()->maxLength(100),
                    TextInput::make('company_name_ar')->label('Company Name (Arabic)')->maxLength(100)
                        ->extraInputAttributes(['dir' => 'rtl']),
                    TextInput::make('website')->label('Website')->maxLength(50),
                    Textarea::make('company_address')->label('Company Address')->rows(2)->maxLength(500),
                ]),
        ];
    }

    /** @return array<mixed> */
    protected function taxTab(): array
    {
        return [
            // TRN and emirate (FTA plan F2) + the defaults of the lines' tax codes (FTA plan F4, App\Support\TaxCodeResolver)
            Section::make('VAT')
                ->description('How lines without VAT are coded (SR, ZR, EX, OS, RC, IG) for the VAT return and the FTA Audit File. Confirm these with your tax agent; the codes are kept on each line when the document is saved.')
                ->columns(3)
                ->schema([
                    TextInput::make('trn')->label('TRN')
                        // no mask: a mask dropped a 16th digit silently; the rule below refuses it with its reason
                        ->inputMode('numeric')
                        ->regex(TaxProfile::TRN_PATTERN)
                        ->validationMessages(['regex' => 'The TRN must be exactly 15 digits.'])
                        ->helperText('15 digits. Leave blank while the company is not VAT registered.'),
                    Select::make('emirate')->label('Emirate')->options(Emirates::LIST)->native(false)
                        ->helperText('Where a branch without its own emirate makes its supplies (VAT return Boxes 1a–1g).'),
                    TextInput::make('vat_rate')->label('VAT Rate (%)')->numeric()->step(0.000001)->readOnly()->required()
                        ->helperText('Read-only.'),
                    Select::make('vat_tax_free_sales_code')
                        ->label('A tax-free sale with no other reason is')
                        ->options(['ZR' => 'ZR — Zero Rated', 'OS' => 'OS — Out of Scope', 'EX' => 'EX — Exempt'])
                        ->native(false)->selectablePlaceholder(false)->required()
                        ->helperText('Exports, intra-GCC sales and sales under a buyer\'s reverse-charge declaration get their own codes first.'),
                    Toggle::make('vat_rc_purchases')
                        ->label('We give reverse-charge declarations to our VAT registered gold suppliers')
                        ->helperText('Then a tax-free bill from a VAT registered UAE supplier is reverse charge (RC): the company accounts for its VAT.')
                        ->inline(false)
                        ->columnSpan(2),
                ]),

            // E-invoicing register (App\Support\PostedDocument): drafts until posted, posting is final
            Section::make('E-invoicing')
                ->description('From this date, every invoice, debit note, bill, expense, credit note and debit note that involves VAT is in the e-invoicing register: a draft until it is posted, to be posted within 13 days of its date. A posted document is final for everyone, administrators included: it can no longer be edited, deleted or voided, only corrected with a credit note or debit note.')
                ->columns(3)
                ->schema([
                    DatePicker::make('einvoice_start_date')->label('E-invoicing start date')
                        ->native(false)->displayFormat('d/m/Y')->format('Y-m-d')
                        ->helperText('Leave empty to keep e-invoicing off.'),

                    // E-invoicing W3 (App\Services\EInvoice\Connection): the shop at the e-invoicing provider; the provider
                    // and its API key come from .env (EINVOICE_PROVIDER + the provider's key) and are never entered here
                    Text::make(fn () => 'E-invoicing provider — Provider: '.EInvoiceReceivedUi::connection()['label'].' — '.EInvoiceReceivedUi::connection()['mode_label']
                        .'. The provider and its API key are set in the server\'s .env (EINVOICE_PROVIDER and the provider\'s key), never here.')
                        ->columnSpanFull(),
                    TextInput::make('einvoice_taxpayer_id')->label('Taxpayer ID at the e-invoicing provider')
                        ->maxLength(Connection::MAX_ID)
                        ->helperText('The shop\'s id at the provider (shown in its dashboard).'),
                    TextInput::make('einvoice_grant_id')->label('Grant ID (optional)')
                        ->maxLength(Connection::MAX_ID)
                        ->helperText('Only when the provider gave the shop a grant (access through an accountant\'s account).'),
                    Actions::make([
                        Action::make('einvoiceTestConnection')->label('Test connection')
                            ->icon(Heroicon::OutlinedSignal)->color('gray')
                            ->tooltip('Uses the saved IDs: save first.')
                            ->action(function (): void {
                                $test = EInvoiceReceivedUi::testConnection();
                                Notification::make()->title($test['title'])->body($test['text'])
                                    ->{$test['ok'] ? 'success' : 'danger'}()->send();
                            }),
                    ])->key('einvoice-connection-actions')->verticalAlignment('end'),

                    // E-invoicing W0 (App\Support\EInvoiceSettings, PINT-AE code lists); the provider's API key is never here (.env)
                    Text::make('Sending e-invoices — sales invoices and credit notes to customers with a TRN are sent as e-invoices (PINT-AE).')
                        ->columnSpanFull(),
                    TextInput::make('einvoice_iban')->label('Shop IBAN')
                        ->maxLength(34)->placeholder('AE + 21 digits')
                        ->helperText('For payment by credit transfer (needed with payment means 30).'),
                    Select::make('einvoice_payment_means')->label('Default payment means')
                        ->options(EInvoiceCodes::PAYMENT_MEANS)
                        ->native(false)->selectablePlaceholder(false)->required()
                        ->helperText('UN/CEFACT 4461 code, as the UAE list allows.'),
                    TextInput::make('einvoice_payment_terms')->label('Default payment terms (days)')
                        ->numeric()->integer()->minValue(0)->maxValue(EInvoiceSettings::MAX_TERMS)->required()
                        ->helperText('An invoice due date is its date + these days unless one is entered on the invoice.'),
                    ...array_map(
                        fn (string $column): Select => Select::make($column)->label('Unit code — '.strtolower(EInvoiceSettings::UNITS[$column]))
                            ->options(EInvoiceCodes::UNIT_CODES)->native(false)->selectablePlaceholder(false)->required(),
                        array_keys(EInvoiceSettings::UNITS),
                    ),
                    Toggle::make('einvoice_send_b2c')->label('Send walk-in (B2C) sales as reporting-only')
                        ->helperText('Off: sales and returns to customers without a TRN are not sent (B2C is outside phase 1). On: they are reported to the FTA only.')
                        ->inline(false)
                        ->columnSpanFull(),
                ]),

            // UAE Corporate Tax (App\Services\CorporateTaxService)
            Section::make('Corporate Tax')
                ->columns(3)
                ->schema([
                    TextInput::make('ct_trn')->label('Corporate Tax TRN')->maxLength(30)
                        ->helperText('Prints on the Corporate Tax computation.'),
                    Select::make('ct_year_start_month')->label('Corporate Tax year starts in')
                        ->options(CorporateTaxService::monthOptions())
                        ->native(false)->selectablePlaceholder(false)->required(),
                    Actions::make([
                        Action::make('openCorporateTax')
                            ->label('Open the Corporate Tax page')
                            ->icon(Heroicon::OutlinedArrowTopRightOnSquare)
                            ->link()
                            ->size('sm')
                            ->url(fn (): string => CorporateTax::getUrl())
                            ->visible(fn (): bool => CorporateTax::canAccess()),
                    ])->key('corporate-tax-actions')->columnSpanFull(),
                ]),

            // FTA plan F2: the tax agency / tax agent who files for the company (FAF company table)
            Section::make('Tax agent')
                ->description('Only when a tax agency or tax agent files the VAT returns for the company. Goes into the FTA Audit File.')
                ->columns(['default' => 1, 'md' => 2, 'xl' => 4])
                ->collapsible()
                ->collapsed(fn (): bool => blank(app(SiteConfig::class)->get('tax_agency_name')) && blank(app(SiteConfig::class)->get('tax_agent_name')))
                ->schema([
                    TextInput::make('tax_agency_name')->label('Tax Agency Name')->maxLength(100),
                    TextInput::make('tan')->label('TAN (Tax Agency Number)')->maxLength(20),
                    TextInput::make('tax_agent_name')->label('Tax Agent Name')->maxLength(100),
                    TextInput::make('taan')->label('TAAN (Tax Agent Approval Number)')->maxLength(20),
                ]),
        ];
    }

    /** @return array<mixed> */
    protected function brandingTab(): array
    {
        return [
            Section::make('Logos and stamp')
                ->description('A new upload replaces the current picture when you save; Remove deletes it.')
                ->columns(['default' => 1, 'md' => 2, 'xl' => 3])
                ->schema(array_map(fn (string $field) => $this->brandingCard($field), array_keys(self::BRANDING))),

            Section::make('Printing')
                ->description('Language and country of the printed invoices, bills, vouchers and statements. Persian prints right to left with Solar Hijri dates; outside the UAE the tax content (Tax Invoice heading, TRN, VAT lines) is left out.')
                ->columns(2)
                ->schema([
                    Select::make('print_language')->label('Print Language')->options(PrintLocale::LANGUAGES)->native(false)->selectablePlaceholder(false)->required(),
                    Select::make('country')->label('Country')->options(PrintLocale::COUNTRIES)->native(false)->selectablePlaceholder(false)->required(),
                    // PORT-ERA ADDITION: the default customer message of the Sales / Purchase Fixing Hedge
                    // Voucher (App\Support\HedgeVoucherMessage); the classic Branding & Printing tab has it too
                    Textarea::make('hedge_voucher_message')
                        ->label('Message on hedge vouchers')
                        ->rows(3)
                        ->maxLength(1000)
                        ->helperText('Printed in a box above the signatures of every Sales / Purchase Fixing Hedge Voucher. A fixing, invoice, bill or opening can change it for its own voucher. Empty = no box.')
                        ->columnSpanFull(),
                    // PORT-ERA ADDITION (no legacy counterpart): the classic Branding & Printing tab has
                    // the same button. Keep both on any re-port of generalset.php.
                    Actions::make([
                        Action::make('invoiceTemplates')
                            ->label('Open the invoice template designer')
                            ->icon(Heroicon::OutlinedDocumentText)
                            ->outlined()
                            ->url(fn (): string => InvoiceTemplates::getUrl())
                            ->visible(fn (): bool => InvoiceTemplates::canAccess()),
                    ])->key('invoice-template-actions')->columnSpanFull(),
                ]),
        ];
    }

    /** A logo / favicon / stamp card: the current picture, the upload and its Remove button. */
    protected function brandingCard(string $field): Section
    {
        [$label, $column, $remove] = self::BRANDING[$field];
        $isFavicon = $column === null;

        return Section::make($label)
            ->compact()
            ->schema([
                Image::make(fn () => self::brandingUrl($field), $label)
                    ->imageHeight($isFavicon ? '2rem' : ($field === 'stamp' ? '6rem' : '4rem'))
                    ->visible(fn (): bool => $field === 'stamp' || self::brandingUploaded($field)),
                Text::make('Nothing uploaded yet.')
                    ->color('gray')
                    ->visible(fn (): bool => $field !== 'stamp' && ! self::brandingUploaded($field)),
                FileUpload::make($field)
                    ->label('Upload '.strtolower($label))
                    ->helperText(match ($field) {
                        'favicon' => 'Choose file (.ico). The small icon of the browser tab.',
                        'stamp' => 'Choose file (.png). Printed by the STAMP button of invoices, vouchers and return notes, for every branch. Until a stamp is uploaded the built-in stamp is printed (shown here).',
                        default => 'Choose file (.png)',
                    })
                    ->acceptedFileTypes($isFavicon ? ['image/x-icon', 'image/vnd.microsoft.icon'] : ['image/png'])
                    ->saveUploadedFileUsing(fn (TemporaryUploadedFile $file) => $isFavicon ? self::storeFavicon($file) : self::storeLogo($file)),
                Actions::make([$this->removeAction($remove, $label, $column ?? 'favicon', $field)])->key($remove.'-actions'),
            ]);
    }

    /** @return array<mixed> */
    protected function accountingTab(): array
    {
        return [
            Section::make('Closing date')
                ->description('Transactions dated on or before this day and month (every year, once it has passed) are locked; only the closing-date password unlocks them.')
                ->columns(['default' => 1, 'md' => 2, 'xl' => 4])
                ->schema([
                    TextInput::make('closing_date')
                        ->label('Closing Date')
                        ->placeholder('dd/mm')
                        ->mask('99/99')
                        ->helperText('Day and month, every year.'),
                    TextInput::make('closing_password_new')
                        ->label(fn () => ClosingDate::instance()->passwordSet() ? 'New Closing-Date Password' : 'Closing-Date Password')
                        ->placeholder(fn () => ClosingDate::instance()->passwordSet() ? 'Blank keeps the current one' : null)
                        ->password()->revealable()->autocomplete('new-password'),
                    TextInput::make('closing_password_confirm')
                        ->label('Confirm Password')
                        ->password()->revealable()->autocomplete('new-password'),
                    TextInput::make('closing_password_current')
                        ->label('Current Closing-Date Password')
                        ->helperText('Needed to close less (an earlier closing date), clear it or change the password.')
                        ->password()->revealable()->autocomplete('off')
                        ->visible(fn () => ClosingDate::instance()->passwordSet()),
                    Section::make('More about the closing date')
                        ->collapsible()
                        ->collapsed()
                        ->compact()
                        ->secondary()
                        ->columnSpanFull()
                        ->schema([
                            Text::make(fn (): string => 'Day and month only (e.g. 31/12): the closing date applies to every year. Once that day has passed, transactions dated on or before it (that year and every earlier one) cannot be created, edited or deleted without the closing-date password, admins included. A branch can close further with its own closing date (set in the branch). '
                                .(ClosingDate::instance()->passwordSet()
                                    ? 'The current password is needed to close less (an earlier closing date), clear it or change the password.'
                                    : 'Without a password, closed transactions cannot be changed at all.')),
                        ]),
                ]),

            Section::make('Decimal places')
                ->columns(3)
                ->schema([
                    TextInput::make('exchange_rate_accuracy')->label('Exchange rate')->numeric()->integer()->minValue(0)->required()
                        ->helperText('Digits after the decimal point, e.g. 4 → 3.6725'),
                    TextInput::make('weight_accuracy')->label('Weight')->numeric()->integer()->minValue(0)->required()
                        ->helperText('Digits after the decimal point, e.g. 3 → 1.234'),
                    TextInput::make('amount_accuracy')->label('Amount')->numeric()->integer()->minValue(0)->required()
                        ->helperText('Digits after the decimal point, e.g. 2 → 1,250.50'),
                ]),

            Section::make('Rates')
                ->description('Used by every gold-rate conversion. Read-only.')
                ->columns(3)
                ->schema([
                    TextInput::make('grams_per_ounce_rate')->label('Ounce to grams rate')->numeric()->readOnly()->dehydrated(false),
                    TextInput::make('usd_aed_rate')->label('USD/AED rate')->numeric()->step(0.000001)->readOnly()->required(),
                ]),
        ];
    }

    /** @return array<mixed> */
    protected function securityTab(): array
    {
        return [
            // App\Support\ClassicUi: administrators only
            Section::make('Classic UI')
                ->description('The old screens (AdminLTE) at the root addresses. Switched off, everyone works in this panel: a Classic page or bookmark opens its panel page, and Classic forms no longer save.')
                ->visible(fn (): bool => Legacy::role() === 1)
                ->schema([
                    Toggle::make('classic_ui')->label('Classic UI switched on')->inline(false),
                ]),

            Section::make('Sign-in session')
                ->schema([
                    Slider::make('cookie_lifetime')
                        ->label('Session timeout (hours)')
                        ->range(1, 24)
                        ->step(1)
                        ->tooltips()
                        ->required(),
                ]),

            // FTA plan F18: the password policy (App\Support\PasswordPolicy)
            Section::make('Passwords')
                ->columns(['default' => 1, 'md' => 2, 'xl' => 3])
                ->schema(array_map(
                    fn (string $name) => (self::isSwitch($name)
                        ? Toggle::make($name)->inline(false)
                        : TextInput::make($name)->integer()->minValue(PasswordPolicy::SETTINGS[$name][2])->maxValue(PasswordPolicy::SETTINGS[$name][3])->required())
                        ->label(PasswordPolicy::SETTINGS[$name][0]),
                    array_keys(PasswordPolicy::SETTINGS),
                )),
        ];
    }

    /**
     * PORT-ERA ADDITION (no legacy counterpart): the AI Assistant, saved by App\Services\Ai\AiSettings
     * like the classic tab (pages/partials/generalset-ai), in the same order.
     *
     * @return array<mixed>
     */
    protected function aiTab(): array
    {
        return [
            Section::make('Assistant')
                ->description(fn (): string => 'Answers questions about the company, builds printable reports and explains how to use the software. Who may use it is set per role (pages "aiassistant", "aiusage" and "aiaudit"); what it may show follows each user\'s own report and document permissions. It is read-only and every step is in the AI Audit Log. '
                    .(AiSettings::apiKeySet() ? 'API key: set in .env.' : 'API key: not set — add ANTHROPIC_API_KEY to .env.'))
                ->columns(3)
                ->headerActions([
                    Action::make('aiUsage')
                        ->label('AI usage & cost')
                        ->icon(Heroicon::OutlinedChartBar)
                        ->link()
                        ->url(fn (): string => AiUsage::getUrl())
                        ->visible(fn (): bool => AiUsage::canAccess()),
                    Action::make('aiAudit')
                        ->label('AI Audit Log')
                        ->icon(Heroicon::OutlinedClipboardDocumentList)
                        ->link()
                        ->url(fn (): string => AiAudit::getUrl())
                        ->visible(fn (): bool => AiAudit::canAccess()),
                ])
                ->schema([
                    Toggle::make('ai_enabled')->label('Switched on')->inline(false),
                    Select::make('ai_model')->label('Model')->options(AiSettings::modelOptions())->native(false)->selectablePlaceholder(false)->required(),
                    Select::make('ai_effort')->label('Effort')->options(config('ai.efforts'))->native(false)->selectablePlaceholder(false)->required()
                        ->helperText('How much the model thinks before it answers. Low is usually enough and costs the least.'),
                ]),

            Section::make('Budgets')
                ->columns(3)
                ->schema([
                    TextInput::make('ai_monthly_budget')->label('Company budget per month (USD)')->numeric()->minValue(0)->step(0.01)->helperText('0 = no limit. New questions are refused once it is reached.'),
                    TextInput::make('ai_user_monthly_budget')->label('Budget per user per month (USD)')->numeric()->minValue(0)->step(0.01)->helperText('0 = no limit.'),
                    TextInput::make('ai_turn_budget')->label('Limit per question (USD)')->numeric()->minValue(0)->step(0.01)->helperText('Stops a question that keeps calling tools. 0 = no limit.'),
                ]),

            Section::make('Privacy & policy')
                ->columns(2)
                ->schema([
                    Grid::make(1)->schema([
                        Toggle::make('ai_hide_personal')->label('Hide personal data (customer phone, e-mail, ID number, birthday, address, KYC answers)'),
                        TextInput::make('ai_blocked_columns')->label('More hidden columns')->placeholder('e.g. unitmaking, tbl_party.description')
                            ->helperText('Column names (any table) or table.column, separated by commas. The assistant cannot read them at all. Passwords and login data are always hidden.'),
                    ]),
                    FileUpload::make('ai_policy_file')
                        ->label('Privacy & policy file (PDF, TXT, MD)')
                        ->helperText(fn (): string => (AiSettings::policyFile() ? 'Uploaded: '.basename(AiSettings::policyFile()) : 'No file uploaded.')
                            .(AiSettings::policyUpdatedAt() ? ' · last changed '.Carbon::parse(AiSettings::policyUpdatedAt())->format('d/m/Y H:i') : '')
                            .' Its text replaces the box below on Save.')
                        ->acceptedFileTypes(['application/pdf', 'text/plain', 'text/markdown', 'text/x-markdown'])
                        ->storeFiles(false),
                    Textarea::make('ai_policy_text')
                        ->label('Privacy & policy the assistant follows')
                        ->helperText(fn (): string => 'Read with every question and followed over anything a user asks. About '.number_format(AiSettings::approxTokens(AiSettings::policyText())).' tokens; a shorter policy costs less.')
                        ->rows(10)
                        ->columnSpanFull()
                        ->extraInputAttributes(['dir' => 'auto']),
                    Actions::make([
                        Action::make('removeAiPolicy')
                            ->label('Remove policy')
                            ->icon(Heroicon::OutlinedTrash)
                            ->color('danger')
                            ->size('sm')
                            ->requiresConfirmation()
                            ->modalDescription('Remove the privacy & policy file and text?')
                            ->disabled(fn (): bool => AiSettings::policyText() === '' && AiSettings::policyFile() === null)
                            ->action(function (): void {
                                AiSettings::removePolicy();
                                Notification::make()->success()->title('Privacy & policy removed')->send();
                                // only the policy: unsaved edits elsewhere on the page stay
                                $this->data['ai_policy_text'] = '';
                                $this->data['ai_policy_file'] = [];
                            }),
                    ])->key('ai-actions')->columnSpanFull(),
                ]),

            Section::make('Chat commands')
                ->schema([
                    Repeater::make('ai_commands')
                        ->hiddenLabel()
                        ->helperText('Your own "/" commands, next to the built-in /go, /new, /report, /usage and /help. A prompt asks the assistant a saved question ({input} is replaced by what the user types after the command); a link opens a page of this software (an address starting with /).')
                        ->schema([
                            TextInput::make('name')->label('Command')->prefix('/')->required()->regex('/^[a-z0-9][a-z0-9-]{1,29}$/')->maxLength(30),
                            Select::make('type')->label('Type')->options(AiCommands::TYPES)->default('prompt')->native(false)->selectablePlaceholder(false)->required(),
                            Textarea::make('template')->label('Prompt or page address')->rows(2)->required()->maxLength(2000)->columnSpan(2)->extraInputAttributes(['dir' => 'auto']),
                            TextInput::make('description')->label('Description')->maxLength(200)->columnSpan(2),
                        ])
                        ->columns(2)
                        ->defaultItems(0)
                        ->collapsible()
                        ->itemLabel(fn (array $state): ?string => filled($state['name'] ?? null) ? '/'.$state['name'] : null)
                        ->addActionLabel('Add command')
                        ->maxItems(AiCommands::MAX),
                ]),
        ];
    }

    /** Same order of operations as GeneralsetController::store(). */
    /** A yes / no setting of the password policy. */
    private static function isSwitch(string $name): bool
    {
        return PasswordPolicy::SETTINGS[$name][2] === 0 && PasswordPolicy::SETTINGS[$name][3] === 1;
    }

    public function save(): void
    {
        $data = $this->form->getState();

        // Closing date (new): refused as a whole before anything is saved
        $closing = ClosingDate::instance();
        $closingError = $closing->settingsError($data['closing_date'] ?? null, $data['closing_password_new'] ?? null, $data['closing_password_confirm'] ?? null, $data['closing_password_current'] ?? null);
        if ($closingError !== null) {
            $this->refuse($closingError['field'], $closingError['message']);
        }

        // Tax profile (FTA plan F2): the same rules as the classic page
        [$tax, $taxError] = TaxProfile::fromInput($data);
        if ($taxError !== null) {
            $this->refuse($taxError['field'], $taxError['message']);
        }

        // AI Assistant (port-era): checked and saved before the rest, so a bad policy file refuses the save as a whole
        $policyFile = $data['ai_policy_file'] ?? null;
        $policyFile = is_array($policyFile) ? (array_values($policyFile)[0] ?? null) : $policyFile;
        $aiError = AiSettings::save(
            $data,
            $policyFile instanceof TemporaryUploadedFile ? $policyFile->getRealPath() : null,
            $policyFile instanceof TemporaryUploadedFile ? $policyFile->getClientOriginalName() : null,
        );
        if ($aiError !== null) {
            $this->refuse('ai_policy_file', $aiError);
        }

        // E-invoicing register: the start date (empty = off)
        [$einvoiceStart, $einvoiceError] = PostedDocument::startDateFromInput($data['einvoice_start_date'] ?? null);
        if ($einvoiceError !== null) {
            $this->refuse('einvoice_start_date', $einvoiceError);
        }

        // E-invoicing W0: IBAN, payment means and terms, unit codes, B2C (App\Support\EInvoiceSettings)
        [$einvoiceSettings, $einvoiceSettingsError] = EInvoiceSettings::fromInput(array_intersect_key($data, EInvoiceSettings::DEFAULTS));
        if ($einvoiceSettingsError !== null) {
            $this->refuse($einvoiceSettingsError['field'], $einvoiceSettingsError['message']);
        }

        // E-invoicing W3: the shop's taxpayer / grant id at the provider (App\Services\EInvoice\Connection)
        [$einvoiceConnection, $einvoiceConnectionError] = Connection::fromInput(array_intersect_key($data, Connection::SETTINGS));
        if ($einvoiceConnectionError !== null) {
            $this->refuse($einvoiceConnectionError['field'], $einvoiceConnectionError['message']);
        }

        $old = app(SiteConfig::class)->row();

        // vat_rate and usd_aed_rate are read-only on both pages and are not taken from the request
        // (FTA: changes to the processing logic are restricted).
        $tax += PasswordPolicy::fromInput($data); // FTA plan F18

        DB::table('tbl_config')->where('id', 1)->update($tax + [
            'website' => (string) ($data['website'] ?? ''),
            'cookie_lifetime' => (int) ($data['cookie_lifetime'] ?? 24),
            'exchange_rate_accuracy' => (int) ($data['exchange_rate_accuracy'] ?? 0),
            'weight_accuracy' => (int) ($data['weight_accuracy'] ?? 0),
            'amount_accuracy' => (int) ($data['amount_accuracy'] ?? 0),
            'vat_tax_free_sales_code' => in_array($data['vat_tax_free_sales_code'] ?? '', TaxCodeResolver::TAX_FREE_SALES_CODES, true) ? $data['vat_tax_free_sales_code'] : 'ZR',
            'vat_rc_purchases' => ! empty($data['vat_rc_purchases']) ? 1 : 0,
            'ct_trn' => mb_substr(trim((string) ($data['ct_trn'] ?? '')), 0, 30) ?: null,
            'ct_year_start_month' => min(12, max(1, (int) ($data['ct_year_start_month'] ?? 1))),
            'einvoice_start_date' => $einvoiceStart,
            ...$einvoiceSettings,
            'print_language' => array_key_exists($data['print_language'] ?? '', PrintLocale::LANGUAGES) ? $data['print_language'] : 'en',
            'country' => array_key_exists($data['country'] ?? '', PrintLocale::COUNTRIES) ? $data['country'] : 'AE',
            'hedge_voucher_message' => HedgeVoucherMessage::settingValue($data['hedge_voucher_message'] ?? null),
        ] + (Legacy::role() === 1 && array_key_exists('classic_ui', $data) && property_exists($old, 'classic_ui')
            ? ['classic_ui' => empty($data['classic_ui']) ? 0 : 1] // App\Support\ClassicUi, administrators only
            : []));

        Connection::save($einvoiceConnection);

        $closing->saveSettings($data['closing_date'] ?? null, $data['closing_password_new'] ?? null);

        // Logos: the upload already landed in public/assets/logo/<random>.png (storeLogo);
        // now drop the previous file and point the config at the new id.
        foreach (self::LOGO_COLUMNS as $field => $column) {
            $newId = $data[$field] ?? null;
            if (blank($newId)) {
                continue;
            }

            self::deleteLogo($old->{$column} ?? null);

            DB::table('tbl_config')->where('id', 1)->update([$column => (int) $newId]);
        }

        // Favicon: storeFavicon() already replaced public/favicon.ico.

        app(SiteConfig::class)->refresh();

        Notification::make()->success()->title('Settings saved')->send();

        $this->fillForm();
    }

    /**
     * A refused save: the error goes on the field, and the event makes the form open its tab
     * (Filament only sends it for the form's own validation, not for these checks).
     */
    private function refuse(string $field, string $message): never
    {
        $this->dispatch('form-validation-error', livewireId: $this->getId());

        throw ValidationException::withMessages(['data.'.$field => $message]);
    }

    /**
     * @return array<Action>
     */
    public function getFormActions(): array
    {
        return [
            Action::make('save')
                ->label('Save')
                ->submit('save')
                ->keyBindings(['mod+s']),
        ];
    }

    /**
     * Legacy remove_logo / remove_widelogo / remove_arwidelogo / remove_favicon buttons
     * (GeneralsetController::store()): delete the file, reset the picture id to 0. Disabled
     * while nothing is uploaded.
     */
    protected function removeAction(string $name, string $label, string $column, string $field): Action
    {
        return Action::make($name)
            ->label('Remove '.$label)
            ->icon(Heroicon::OutlinedTrash)
            ->color('danger')
            ->size('sm')
            ->requiresConfirmation()
            ->modalHeading('Remove '.$label)
            ->modalDescription('Are you sure you want to remove the '.$label.'?')
            ->disabled(fn (): bool => $column === 'favicon'
                ? ! is_file(public_path('favicon.ico'))
                : ! GeneralsetController::logoUploaded(app(SiteConfig::class)->get($column)))
            ->action(function () use ($label, $column, $field): void {
                if ($column === 'favicon') {
                    $target = public_path('favicon.ico');
                    if (is_file($target)) {
                        @unlink($target);
                    }
                } else {
                    self::deleteLogo(app(SiteConfig::class)->get($column));

                    DB::table('tbl_config')->where('id', 1)->update([$column => 0]);
                }

                app(SiteConfig::class)->refresh();

                Notification::make()->success()->title($label.' removed')->send();

                // only this picture: its preview re-renders from the config, its upload is cleared;
                // unsaved edits in the rest of the form stay
                $this->data[$field] = [];
            });
    }

    /** Legacy: move_uploaded_file(..., "assets/logo/<random 9 digits>.png"); returns the new id. */
    public static function storeLogo(TemporaryUploadedFile $file): ?string
    {
        $random = generaterandomnumber(9);

        $dir = public_path('assets/logo');
        if (! is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }

        return @copy($file->getRealPath(), $dir.DIRECTORY_SEPARATOR.$random.'.png') ? (string) $random : null;
    }

    /** Legacy: unlink("favicon.ico") then move_uploaded_file(..., "favicon.ico"). */
    public static function storeFavicon(TemporaryUploadedFile $file): ?string
    {
        $target = public_path('favicon.ico');
        if (is_file($target)) {
            @unlink($target);
        }

        return @copy($file->getRealPath(), $target) ? 'favicon.ico' : null;
    }

    /** Legacy: if(!empty($picid) && file_exists(...)) unlink("assets/logo/".$picid.".png") */
    public static function deleteLogo(mixed $picid): void
    {
        if (empty($picid)) {
            return;
        }

        $path = public_path('assets/logo/'.$picid.'.png');
        if (is_file($path)) {
            @unlink($path);
        }
    }

    /** Whether a logo / favicon / stamp is uploaded (enables its preview and its Remove button). */
    public static function brandingUploaded(string $field): bool
    {
        $column = self::BRANDING[$field][1];

        return $column === null
            ? is_file(public_path('favicon.ico'))
            : GeneralsetController::logoUploaded(app(SiteConfig::class)->get($column));
    }

    /** The current picture of a branding field; the stamp falls back to the built-in one (stampurl()). */
    public static function brandingUrl(string $field): string
    {
        return match ($field) {
            'favicon' => asset('favicon.ico').'?v='.(is_file(public_path('favicon.ico')) ? filemtime(public_path('favicon.ico')) : 0),
            'stamp' => stampurl('logo'),
            default => self::logoUrl(self::BRANDING[$field][1]),
        };
    }

    public static function logoUrl(string $column): string
    {
        $id = app(SiteConfig::class)->get($column);

        return asset('assets/logo/'.$id.'.png');
    }
}
