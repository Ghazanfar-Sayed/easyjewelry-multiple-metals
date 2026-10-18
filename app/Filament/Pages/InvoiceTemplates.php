<?php

namespace App\Filament\Pages;

use App\Support\InvoiceTemplate as T;
use App\Support\LegacyAccess;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Concerns\InteractsWithFormActions;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/**
 * Settings > Invoice Templates — the panel twin of the classic /invoicetemplate designer
 * (App\Http\Controllers\Pages\InvoicetemplateController + pages/invoicetemplate.blade.php).
 *
 * PORT-ERA FEATURE: there is no legacy invoicetemplate.php, so this class deliberately carries no
 * "Filament replacement for <file>.php" marker — scripts/find_counterparts.py greps that phrase
 * for legacy file names and would be sent looking for a baseline that does not exist.
 *
 * Both screens build their controls by looping App\Support\InvoiceTemplate's constants and save
 * through InvoiceTemplate::save(), whose normalize() accepts this page's repeater shape and the
 * classic page's POST shape alike — so the two cannot offer different options or store different
 * JSON (tests/Unit/InvoiceTemplateTest::test_classic_and_filament_shapes_agree).
 *
 * Unlike GeneralSettings this page does NOT use HasReadableWidth: the preview pane and the
 * ten-column wholesale repeater need the panel's full width.
 *
 * @property-read Schema $form
 */
class InvoiceTemplates extends Page
{
    use InteractsWithFormActions;

    protected static string|BackedEnum|null $navigationIcon = null;   // the group carries the icon

    protected static string|UnitEnum|null $navigationGroup = 'Settings';

    protected static ?string $navigationLabel = 'Invoice Templates';

    protected static ?string $title = 'Invoice Templates';

    protected static ?int $navigationSort = 3;                        // General 1, Backup 2

    protected static ?string $slug = 'invoice-templates';

    protected string $view = 'filament.pages.invoice-templates';

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    /** Which document the preview shows; follows the tab the user last edited. */
    public string $previewDocument = 'retail';

    /** The rendered sample sheet, bound to the preview iframe's srcdoc. */
    public string $previewHtml = '';

    public static function canAccess(): bool
    {
        return LegacyAccess::allows('invoicetemplate');
    }

    public function mount(): void
    {
        $this->fillForm();
    }

    protected function fillForm(): void
    {
        $this->form->fill([
            'retail' => T::config('retail'),
            'wholesale' => T::config('wholesale'),
        ]);

        $this->refreshPreview();
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Form::make([
                    Tabs::make('Documents')
                        ->persistTabInQueryString('doc')
                        ->tabs(array_map(
                            fn (string $doc): Tab => $this->documentTab($doc),
                            array_keys(T::DOCUMENTS),
                        )),

                    Section::make('Preview')
                        ->description('Sample data — no invoice is read or written, and no "Printed" audit entry is recorded. Shows the settings above, saved or not.')
                        ->headerActions([
                            Action::make('refreshPreview')
                                ->label('Refresh')
                                ->icon(Heroicon::OutlinedArrowPath)
                                ->link()
                                ->action(fn () => $this->refreshPreview()),
                            Action::make('openPreview')
                                ->label('Open in new tab')
                                ->icon(Heroicon::OutlinedArrowTopRightOnSquare)
                                ->link()
                                ->color('gray')
                                ->url(fn (): string => route('admin.print.invoice-template', ['doc' => $this->previewDocument]), shouldOpenInNewTab: true),
                        ])
                        ->schema([View::make('filament.pages.invoice-templates.preview')]),
                ])
                    ->id('form')
                    ->livewireSubmitHandler('save')
                    ->footer([Actions::make($this->getFormActions())->key('form-actions')]),
            ])
            ->statePath('data');
    }

    /** One tab per document, built from the same constants the classic Blade loops over. */
    protected function documentTab(string $doc): Tab
    {
        $label = T::DOCUMENTS[$doc];

        return Tab::make($label)
            ->badge(fn (): string => ($this->data[$doc]['enabled'] ?? false) ? 'My template' : 'Built-in')
            ->badgeColor(fn (): string => ($this->data[$doc]['enabled'] ?? false) ? 'success' : 'gray')
            ->schema([
                Callout::make('Opt in')
                    ->info()
                    ->description('Off = the built-in sheet is printed, exactly as before. Your settings are kept either way, so switching back and forth never loses a design.'),

                Toggle::make($doc.'.enabled')
                    ->label('Use my template for the '.strtolower($label))
                    ->inline(false)
                    ->live()
                    ->afterStateUpdated(fn () => $this->touch($doc)),

                Section::make('Page')
                    ->columns(5)
                    ->description('Margins are logical: "start" is the left edge on an English sheet and the right edge on a Persian one.')
                    ->schema([
                        Select::make($doc.'.paper')
                            ->label('Paper Size')
                            ->options(T::PAPERS)
                            ->native(false)
                            ->selectablePlaceholder(false)
                            ->required(),
                        $this->number($doc, 'margin_top', 'Margin Top (mm)'),
                        $this->number($doc, 'margin_end', 'Margin End (mm)'),
                        $this->number($doc, 'margin_bottom', 'Margin Bottom (mm)'),
                        $this->number($doc, 'margin_start', 'Margin Start (mm)'),
                    ]),

                Section::make('Typography & colours')
                    ->columns(5)
                    ->schema([
                        Select::make($doc.'.font_family')
                            ->label('Font')
                            ->options(T::FONTS)
                            ->native(false)
                            ->selectablePlaceholder(false)
                            ->required()
                            ->helperText('Persian always prints in the bundled Vazirmatn font.'),
                        $this->number($doc, 'font_size', 'Font Size (pt)'),
                        $this->number($doc, 'row_height_px', 'Row Height (px)'),
                        $this->number($doc, 'border_px', 'Table Border (px)'),
                        $this->number($doc, 'min_rows', 'Minimum Rows'),
                    ]),

                Section::make('Colours')
                    ->columns(6)
                    ->schema(array_map(
                        fn (string $key, array $meta): ColorPicker => ColorPicker::make($doc.'.colors.'.$key)
                            ->label($meta[0])
                            ->hex()
                            ->required()
                            ->live(onBlur: true)
                            ->afterStateUpdated(fn () => $this->touch($doc)),
                        array_keys(T::COLORS),
                        array_values(T::COLORS),
                    )),

                Section::make('Sections')
                    ->description('Switching a part off leaves it out. Switching it on never adds tax content that the print language and country rules already suppress.')
                    ->schema([
                        Grid::make(['default' => 1, 'md' => 2, 'xl' => 4])->schema(array_map(
                            fn (string $key, array $meta): Toggle => Toggle::make($doc.'.sections.'.$key)
                                ->label($meta[0])
                                ->helperText($meta[1] ?: null)
                                ->inline(false)
                                ->live()
                                ->afterStateUpdated(fn () => $this->touch($doc)),
                            array_keys(T::SECTIONS[$doc]),
                            array_values(T::SECTIONS[$doc]),
                        )),
                    ]),

                Section::make('Customer block fields')
                    ->schema([
                        Grid::make(['default' => 1, 'md' => 3, 'xl' => 5])->schema(array_map(
                            fn (string $key, string $text): Toggle => Toggle::make($doc.'.party_fields.'.$key)
                                ->label($text)
                                ->inline(false)
                                ->live()
                                ->afterStateUpdated(fn () => $this->touch($doc)),
                            array_keys(T::PARTY_FIELDS),
                            array_values(T::PARTY_FIELDS),
                        )),
                    ]),

                Section::make('Item table columns')
                    ->description('Drag or use the arrows to reorder, rename the printed heading, switch a column off. The column totals row follows the same order; the totals block under the table is separate, because it reads the invoice rather than the lines.')
                    ->schema([
                        Repeater::make($doc.'.columns')
                            ->hiddenLabel()
                            // The column set is fixed by the renderer: a deleted column would be
                            // silently resurrected by normalize() and look like a bug.
                            ->addable(false)
                            ->deletable(false)
                            ->reorderable()
                            ->reorderableWithButtons()
                            ->itemLabel(fn (?array $state): string => (T::COLUMNS[$doc][$state['key'] ?? ''] ?? '?')
                                .(($state['visible'] ?? false) ? '' : ' — hidden'))
                            ->columns(3)
                            ->live()
                            ->afterStateUpdated(fn () => $this->touch($doc))
                            ->schema([
                                // Carries the identity through a reorder.
                                Hidden::make('key'),
                                TextInput::make('label')
                                    ->label('Printed Heading')
                                    ->maxLength(40)
                                    // $get is scoped to the repeater item, so this shows the
                                    // built-in heading of THIS column as the placeholder.
                                    ->placeholder(fn (Get $get): string => T::COLUMNS[$doc][(string) $get('key')] ?? ''),
                                Toggle::make('visible')->label('Show')->inline(false),
                                Select::make('align')
                                    ->label('Align')
                                    ->options(T::ALIGNMENTS)
                                    ->native(false)
                                    ->selectablePlaceholder(false),
                            ]),
                    ]),

                Section::make('Texts')
                    ->columns(3)
                    ->description('Plain text; line breaks are kept. HTML is printed as typed, never as markup.')
                    ->schema([
                        $this->text($doc, 'header_note', 'Header Note'),
                        $this->text($doc, 'footer_text', 'Footer'),
                        $this->text($doc, 'terms', 'Terms & Conditions'),
                    ]),

                Section::make('Stamp')
                    ->columns(4)
                    ->description('A negative offset lifts the stamp up into the blank band of the table.')
                    ->schema([
                        Select::make($doc.'.stamp_align')
                            ->label('Stamp Position')
                            ->options(T::ALIGNMENTS)
                            ->native(false)
                            ->selectablePlaceholder(false),
                        $this->number($doc, 'stamp_width_mm', 'Stamp Width (mm)'),
                        $this->number($doc, 'stamp_offset_mm', 'Stamp Offset (mm)'),
                        Toggle::make($doc.'.repeat_heading')
                            ->label('Repeat headings on page 2')
                            ->inline(false)
                            ->live()
                            ->afterStateUpdated(fn () => $this->touch($doc)),
                    ]),

                Actions::make([$this->resetAction($doc)])->key($doc.'-reset-actions'),
            ]);
    }

    /** A clamped integer input, with the same bounds the classic page and normalize() use. */
    protected function number(string $doc, string $field, string $label): TextInput
    {
        [$min, $max] = T::NUMBERS[$field];

        return TextInput::make($doc.'.'.$field)
            ->label($label)
            ->numeric()
            ->integer()
            ->minValue($min)
            ->maxValue($max)
            ->required()
            ->live(onBlur: true)
            ->afterStateUpdated(fn () => $this->touch($doc));
    }

    protected function text(string $doc, string $field, string $label): Textarea
    {
        return Textarea::make($doc.'.'.$field)
            ->label($label)
            ->rows(3)
            ->maxLength(T::TEXT_LIMITS[$field])
            ->live(onBlur: true)
            ->afterStateUpdated(fn () => $this->touch($doc));
    }

    /** A field of $doc changed: point the preview at that document and redraw it. */
    public function touch(string $doc): void
    {
        $this->previewDocument = T::isDocument($doc) ? $doc : 'retail';

        $this->refreshPreview();
    }

    /**
     * Redraw the preview from the CURRENT, unsaved form state. Reads and writes nothing: the
     * sheet is drawn on InvoiceTemplateSample, which is literal PHP.
     */
    public function refreshPreview(): void
    {
        $doc = T::isDocument($this->previewDocument) ? $this->previewDocument : 'retail';

        $state = (array) ($this->form->getRawState()[$doc] ?? []);

        $this->previewHtml = T::renderPreview($doc, $state === [] ? T::config($doc) : $state)->render();
    }

    public function save(): void
    {
        $data = $this->form->getState();

        foreach (array_keys(T::DOCUMENTS) as $doc) {
            T::save($doc, (array) ($data[$doc] ?? []));
        }

        Notification::make()->success()->title('Invoice templates saved')->send();

        $this->fillForm();
    }

    /** @return array<Action> */
    public function getFormActions(): array
    {
        return [
            Action::make('save')->label('Save')->submit('save')->keyBindings(['mod+s']),
        ];
    }

    /** The panel's twin of the classic "Restore Defaults" submit button (reset_<doc>). */
    protected function resetAction(string $doc): Action
    {
        return Action::make('reset'.ucfirst($doc))
            ->label('Restore Defaults')
            ->icon(Heroicon::OutlinedArrowUturnLeft)
            ->color('danger')
            ->requiresConfirmation()
            ->modalHeading('Restore the built-in '.strtolower(T::DOCUMENTS[$doc]).' template')
            ->modalDescription('Your changes to this template are lost. The other template is untouched.')
            ->action(function () use ($doc): void {
                T::reset($doc);

                Notification::make()->success()->title(T::DOCUMENTS[$doc].' template restored')->send();

                $this->fillForm();
            });
    }
}
