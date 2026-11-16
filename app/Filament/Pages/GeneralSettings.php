<?php

namespace App\Filament\Pages;

use App\Filament\Pages\Support\HasReadableWidth;
use App\Http\Controllers\Pages\GeneralsetController;
use App\Services\Ai\AiCommands;
use App\Services\Ai\AiSettings;
use App\Services\CorporateTaxService;
use App\Services\SiteConfig;
use App\Support\ClosingDate;
use App\Support\Emirates;
use App\Support\LegacyAccess;
use App\Support\PasswordPolicy;
use App\Support\PrintLocale;
use App\Support\TaxCodeResolver;
use App\Support\TaxProfile;
use BackedEnum;
use Filament\Actions\Action;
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
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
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
            'ct_year_start_month' => min(12, max(1, (int) ($r->ct_year_start_month ?? 1))),
            'cookie_lifetime' => (int) ($r->cookie_lifetime ?? 24),
            // FTA plan F18
            ...array_map(fn (string $name) => PasswordPolicy::setting($name), array_combine(array_keys(PasswordPolicy::SETTINGS), array_keys(PasswordPolicy::SETTINGS))),
            'exchange_rate_accuracy' => (int) ($r->exchange_rate_accuracy ?? 4),
            'weight_accuracy' => (int) ($r->weight_accuracy ?? 3),
            'amount_accuracy' => (int) ($r->amount_accuracy ?? 2),
            'vat_rate' => $r->vat_rate ?? 0,
            // The legacy form displayed the stored value divided by 0.27218291 (not saved).
            'grams_per_ounce_rate' => $r->grams_per_ounce_rate ?? 0,
            'usd_aed_rate' => $r->usd_aed_rate ?? 3.674,
            'print_language' => PrintLocale::language(),
            'country' => PrintLocale::country(),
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
                    Section::make('Company')
                        ->description('The legal name, address, emirate and TRN print on tax invoices and go into the VAT return and the FTA Audit File.')
                        ->columns(3)
                        ->schema([
                            TextInput::make('company_name')->label('Company Name')->required()->maxLength(100),
                            TextInput::make('company_name_ar')->label('Company Name (Arabic)')->maxLength(100)
                                ->extraInputAttributes(['dir' => 'rtl']),
                            TextInput::make('website')->label('Website')->maxLength(50),
                            TextInput::make('trn')->label('TRN')
                                ->mask('999999999999999')
                                ->regex(TaxProfile::TRN_PATTERN)
                                ->validationMessages(['regex' => 'The TRN must be exactly 15 digits.'])
                                ->helperText('15 digits. Leave blank while the company is not VAT registered.'),
                            // UAE Corporate Tax (App\Services\CorporateTaxService)
                            TextInput::make('ct_trn')->label('Corporate Tax TRN')->maxLength(30)
                                ->helperText('Prints on the Corporate Tax computation.'),
                            Select::make('ct_year_start_month')->label('Corporate Tax year starts in')
                                ->options(CorporateTaxService::monthOptions())
                                ->native(false)->selectablePlaceholder(false)->required(),
                            Select::make('emirate')->label('Emirate')->options(Emirates::LIST)->native(false)
                                ->helperText('Where a branch without its own emirate makes its supplies (VAT return Boxes 1a–1g).'),
                            Textarea::make('company_address')->label('Company Address')->rows(2)->maxLength(500),
                        ]),

                    // FTA plan F2: the tax agency / tax agent who files for the company (FAF company table)
                    Section::make('Tax agent')
                        ->description('Only when a tax agency or tax agent files the VAT returns for the company. Goes into the FTA Audit File.')
                        ->columns(4)
                        ->collapsible()
                        ->collapsed(fn (): bool => blank(app(SiteConfig::class)->get('tax_agency_name')) && blank(app(SiteConfig::class)->get('tax_agent_name')))
                        ->schema([
                            TextInput::make('tax_agency_name')->label('Tax Agency Name')->maxLength(100),
                            TextInput::make('tan')->label('TAN (Tax Agency Number)')->maxLength(20),
                            TextInput::make('tax_agent_name')->label('Tax Agent Name')->maxLength(100),
                            TextInput::make('taan')->label('TAAN (Tax Agent Approval Number)')->maxLength(20),
                        ]),

                    // FTA plan F4 (App\Support\TaxCodeResolver): the defaults of the tax codes of the lines
                    Section::make('VAT rules')
                        ->description('How lines without VAT are coded (SR, ZR, EX, OS, RC, IG) for the VAT return and the FTA Audit File. Confirm these with your tax agent; the codes are kept on each line when the document is saved.')
                        ->columns(2)
                        ->collapsible()
                        ->schema([
                            Select::make('vat_tax_free_sales_code')
                                ->label('A tax-free sale with no other reason is')
                                ->options(['ZR' => 'ZR — Zero Rated', 'OS' => 'OS — Out of Scope', 'EX' => 'EX — Exempt'])
                                ->native(false)->selectablePlaceholder(false)->required()
                                ->helperText('Exports, intra-GCC sales and sales under a buyer\'s reverse-charge declaration get their own codes first.'),
                            Toggle::make('vat_rc_purchases')
                                ->label('We give reverse-charge declarations to our VAT registered gold suppliers')
                                ->helperText('Then a tax-free bill from a VAT registered UAE supplier is reverse charge (RC): the company accounts for its VAT.'),
                        ]),

                    Section::make('Printing')
                        ->description('Language and country of the printed invoices, bills, vouchers and statements. Persian prints right to left with Solar Hijri dates; outside the UAE the tax content (Tax Invoice heading, TRN, VAT lines) is left out.')
                        ->columns(2)
                        ->schema([
                            Select::make('print_language')->label('Print Language')->options(PrintLocale::LANGUAGES)->native(false)->selectablePlaceholder(false)->required(),
                            Select::make('country')->label('Country')->options(PrintLocale::COUNTRIES)->native(false)->selectablePlaceholder(false)->required(),
                        ]),

                    Section::make('Closing date')
                        ->description('Day and month only (e.g. 31/12) — the closing date applies to every year: once that day has passed, transactions dated on or before it (that year and every earlier one) cannot be created, edited or deleted without the closing-date password — admins included. A branch can close further with its own closing date. Without a password, closed transactions cannot be changed at all.')
                        ->columns(4)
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
                        ]),

                    Section::make('Logos')
                        ->description('Current pictures are shown next to each upload; a new upload replaces the old file, Remove deletes it.')
                        ->columns(2)
                        ->schema([
                            Grid::make(1)->schema([
                                Image::make(fn () => self::logoUrl('logopicid'), 'Logo')->imageHeight('4rem'),
                                FileUpload::make('logo')
                                    ->label('Logo')
                                    ->helperText('Choose file (.png)')
                                    ->acceptedFileTypes(['image/png'])
                                    ->saveUploadedFileUsing(fn (TemporaryUploadedFile $file) => self::storeLogo($file)),
                                Actions::make([$this->removeAction('removeLogo', 'Logo', 'logopicid')])->key('removeLogo-actions'),
                            ]),
                            Grid::make(1)->schema([
                                Image::make(fn () => self::logoUrl('widelogopicid'), 'Wide Logo')->imageHeight('4rem'),
                                FileUpload::make('widelogo')
                                    ->label('Wide Logo')
                                    ->helperText('Choose file (.png)')
                                    ->acceptedFileTypes(['image/png'])
                                    ->saveUploadedFileUsing(fn (TemporaryUploadedFile $file) => self::storeLogo($file)),
                                Actions::make([$this->removeAction('removeWideLogo', 'Wide Logo', 'widelogopicid')])->key('removeWideLogo-actions'),
                            ]),
                            Grid::make(1)->schema([
                                Image::make(fn () => self::logoUrl('widelogoarpicid'), 'Wide Logo (Arabic)')->imageHeight('4rem'),
                                FileUpload::make('arwidelogo')
                                    ->label('Wide Logo (Arabic)')
                                    ->helperText('Choose file (.png)')
                                    ->acceptedFileTypes(['image/png'])
                                    ->saveUploadedFileUsing(fn (TemporaryUploadedFile $file) => self::storeLogo($file)),
                                Actions::make([$this->removeAction('removeArWideLogo', 'Arabic Wide Logo', 'widelogoarpicid')])->key('removeArWideLogo-actions'),
                            ]),
                            Grid::make(1)->schema([
                                Image::make(fn () => asset('favicon.ico').'?v='.(is_file(public_path('favicon.ico')) ? filemtime(public_path('favicon.ico')) : 0), 'Favicon')->imageHeight('2rem'),
                                FileUpload::make('favicon')
                                    ->label('Favicon')
                                    ->helperText('Choose file (.ico)')
                                    ->acceptedFileTypes(['image/x-icon', 'image/vnd.microsoft.icon'])
                                    ->saveUploadedFileUsing(fn (TemporaryUploadedFile $file) => self::storeFavicon($file)),
                                Actions::make([$this->removeAction('removeFavicon', 'Favicon', 'favicon')])->key('removeFavicon-actions'),
                            ]),
                        ]),

                    Section::make('Stamp')
                        ->description('Printed by the STAMP button of invoices, vouchers and return notes, for every branch. Until a stamp is uploaded the built-in stamp is printed (shown here).')
                        ->columns(2)
                        ->schema([
                            Grid::make(1)->schema([
                                Image::make(fn () => stampurl('logo'), 'Stamp')->imageHeight('7rem'),
                                FileUpload::make('stamp')
                                    ->label('Stamp')
                                    ->helperText('Choose file (.png)')
                                    ->acceptedFileTypes(['image/png'])
                                    ->saveUploadedFileUsing(fn (TemporaryUploadedFile $file) => self::storeLogo($file)),
                                Actions::make([$this->removeAction('removeStamp', 'Stamp', 'stamppicid')])->key('removeStamp-actions'),
                            ]),
                        ]),

                    Section::make('Accuracy')
                        ->columns(3)
                        ->schema([
                            TextInput::make('exchange_rate_accuracy')->label('Exchange Rate Accuracy')->numeric()->integer()->minValue(0)->required(),
                            TextInput::make('weight_accuracy')->label('Weight Accuracy')->numeric()->integer()->minValue(0)->required(),
                            TextInput::make('amount_accuracy')->label('Amount Accuracy')->numeric()->integer()->minValue(0)->required(),
                        ]),

                    Section::make('Rates')
                        ->description('These values were read-only on the legacy page.')
                        ->columns(3)
                        ->schema([
                            TextInput::make('vat_rate')->label('VAT Rate (%)')->numeric()->step(0.000001)->readOnly()->required(),
                            TextInput::make('grams_per_ounce_rate')->label('Ounce To Grams Rate')->numeric()->readOnly()->dehydrated(false),
                            TextInput::make('usd_aed_rate')->label('USD/AED Rate')->numeric()->step(0.000001)->readOnly()->required(),
                        ]),

                    Section::make('Session')
                        ->schema([
                            Slider::make('cookie_lifetime')
                                ->label('Timeout (Hours)')
                                ->range(1, 24)
                                ->step(1)
                                ->tooltips()
                                ->required(),
                        ]),

                    // FTA plan F18: the password policy (App\Support\PasswordPolicy)
                    Section::make('Passwords')
                        ->columns(3)
                        ->schema(array_map(
                            fn (string $name) => (self::isSwitch($name)
                                ? Toggle::make($name)->inline(false)
                                : TextInput::make($name)->integer()->minValue(PasswordPolicy::SETTINGS[$name][2])->maxValue(PasswordPolicy::SETTINGS[$name][3])->required())
                                ->label(PasswordPolicy::SETTINGS[$name][0]),
                            array_keys(PasswordPolicy::SETTINGS),
                        )),

                    // PORT-ERA ADDITION (no legacy counterpart): the AI Assistant, saved by
                    // App\Services\Ai\AiSettings like the classic card (pages/partials/generalset-ai).
                    Section::make('AI Assistant')
                        ->id('ai-assistant')
                        ->description(fn (): string => 'Answers questions about the company, builds printable reports and explains how to use the software. Who may use it is set per role (pages "aiassistant", "aiusage", "aiaudit"); what it may show follows each user\'s own report and document permissions. It is read-only and every step is in the AI Audit Log. '
                            .(AiSettings::apiKeySet() ? 'API key: set in .env.' : 'API key: not set — add ANTHROPIC_API_KEY to .env.'))
                        ->collapsible()
                        ->schema([
                            Grid::make(3)->schema([
                                Toggle::make('ai_enabled')->label('Switched on')->inline(false),
                                Select::make('ai_model')->label('Model')->options(AiSettings::modelOptions())->native(false)->selectablePlaceholder(false)->required(),
                                Select::make('ai_effort')->label('Effort')->options(config('ai.efforts'))->native(false)->selectablePlaceholder(false)->required()
                                    ->helperText('How much the model thinks before it answers. Low is usually enough and costs the least.'),
                            ]),
                            Grid::make(3)->schema([
                                TextInput::make('ai_monthly_budget')->label('Company budget per month (USD)')->numeric()->minValue(0)->step(0.01)->helperText('0 = no limit. New questions are refused once it is reached.'),
                                TextInput::make('ai_user_monthly_budget')->label('Budget per user per month (USD)')->numeric()->minValue(0)->step(0.01)->helperText('0 = no limit.'),
                                TextInput::make('ai_turn_budget')->label('Limit per question (USD)')->numeric()->minValue(0)->step(0.01)->helperText('Stops a question that keeps calling tools. 0 = no limit.'),
                            ]),
                            Grid::make(2)->schema([
                                Grid::make(1)->schema([
                                    Toggle::make('ai_hide_personal')->label('Hide personal data (customer phone, e-mail, ID number, birthday, address, KYC answers)'),
                                    TextInput::make('ai_blocked_columns')->label('More hidden columns')->placeholder('e.g. unitmaking, tbl_party.description')
                                        ->helperText('Column names (any table) or table.column, separated by commas. The assistant cannot read them at all. Passwords and login data are always hidden.'),
                                ]),
                                FileUpload::make('ai_policy_file')
                                    ->label('Privacy & policy file (PDF, TXT, MD)')
                                    ->helperText(fn (): string => (AiSettings::policyFile() ? 'Uploaded: '.basename(AiSettings::policyFile()) : 'No file uploaded.').' Its text replaces the box below on Save.')
                                    ->acceptedFileTypes(['application/pdf', 'text/plain', 'text/markdown', 'text/x-markdown'])
                                    ->storeFiles(false),
                            ]),
                            Repeater::make('ai_commands')
                                ->label('Chat commands')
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
                            Textarea::make('ai_policy_text')
                                ->label('Privacy & policy the assistant follows')
                                ->helperText(fn (): string => 'Read with every question and followed over anything a user asks. About '.number_format(AiSettings::approxTokens(AiSettings::policyText())).' tokens; a shorter policy costs less.')
                                ->rows(10)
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
                                        $this->fillForm();
                                    }),
                                Action::make('aiUsage')
                                    ->label('AI usage & cost')
                                    ->icon(Heroicon::OutlinedChartBar)
                                    ->link()
                                    ->url(fn (): string => AiUsage::getUrl())
                                    ->visible(fn (): bool => AiUsage::canAccess()),
                            ])->key('ai-actions'),
                        ]),

                    // PORT-ERA ADDITION (no legacy counterpart): the classic /generalset card
                    // header carries the same link. Keep both on any re-port of generalset.php.
                    Section::make('Invoice templates')
                        ->description('Design the retail and wholesale invoice sheets: item-table columns, which parts print, paper, fonts, colours and your own header, footer and terms. Until a template is switched on there, the built-in sheet prints.')
                        ->schema([
                            Actions::make([
                                Action::make('invoiceTemplates')
                                    ->label('Open the invoice template designer')
                                    ->icon(Heroicon::OutlinedDocumentText)
                                    ->url(fn (): string => InvoiceTemplates::getUrl())
                                    ->visible(fn (): bool => InvoiceTemplates::canAccess()),
                            ])->key('invoice-template-actions'),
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
            throw ValidationException::withMessages(['data.'.$closingError['field'] => $closingError['message']]);
        }

        // AI Assistant (port-era): checked and saved first, so a bad policy file refuses the save as a whole
        $policyFile = $data['ai_policy_file'] ?? null;
        $policyFile = is_array($policyFile) ? (array_values($policyFile)[0] ?? null) : $policyFile;
        $aiError = AiSettings::save(
            $data,
            $policyFile instanceof TemporaryUploadedFile ? $policyFile->getRealPath() : null,
            $policyFile instanceof TemporaryUploadedFile ? $policyFile->getClientOriginalName() : null,
        );
        if ($aiError !== null) {
            throw ValidationException::withMessages(['data.ai_policy_file' => $aiError]);
        }

        // Tax profile (FTA plan F2): the same rules as the classic page
        [$tax, $taxError] = TaxProfile::fromInput($data);
        if ($taxError !== null) {
            throw ValidationException::withMessages(['data.'.$taxError['field'] => $taxError['message']]);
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
            'print_language' => array_key_exists($data['print_language'] ?? '', PrintLocale::LANGUAGES) ? $data['print_language'] : 'en',
            'country' => array_key_exists($data['country'] ?? '', PrintLocale::COUNTRIES) ? $data['country'] : 'AE',
        ]);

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
    protected function removeAction(string $name, string $label, string $column): Action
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
            ->action(function () use ($label, $column): void {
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

                $this->fillForm();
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

    public static function logoUrl(string $column): string
    {
        $id = app(SiteConfig::class)->get($column);

        return asset('assets/logo/'.$id.'.png');
    }
}
