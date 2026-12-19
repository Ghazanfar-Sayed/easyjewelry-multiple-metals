<?php

namespace App\Filament\Support;

use App\Support\HedgeVoucherMessage;
use Filament\Forms\Components\Textarea;

/**
 * "Message on hedge voucher": the per-voucher override of the Settings > Printing default
 * (App\Support\HedgeVoucherMessage). Starts with what would print; clear it to print no message.
 * On a document form ($hedgeField = invoicehedgetype / billhedgetype / openinghedgetype) it shows only
 * while Hedge is chosen (Fix or Unfix) — in the browser, so the field never re-renders the form.
 * The pages store it themselves (HedgeVoucherMessage::storeFromState), after the document is saved.
 */
final class HedgeVoucherMessageField
{
    public static function make(?string $hedgeField = null): Textarea
    {
        $field = Textarea::make(HedgeVoucherMessage::FIELD)
            ->label('Message on hedge voucher')
            ->rows(3)
            ->maxLength(HedgeVoucherMessage::MAX_LENGTH)
            ->default(fn (): string => HedgeVoucherMessage::default())
            ->helperText('Printed in a box on the hedge voucher. Leave it as it is to follow Settings › Printing; clear it to print no message.')
            ->columnSpanFull();

        if ($hedgeField !== null) {
            // single quotes: the expression sits in a double-quoted HTML attribute, so json_encode()'s quotes cut it short
            $field->visibleJs("\$get('".addslashes($hedgeField)."') == 1");
        }

        return $field;
    }
}
