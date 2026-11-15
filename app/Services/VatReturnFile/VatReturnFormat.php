<?php

namespace App\Services\VatReturnFile;

/** One layout of the VAT return file (FTA plan F13): the FTA's own schema will be one more of these. */
interface VatReturnFormat
{
    public function contentType(): string;

    /** @param  array<string, mixed>  $payload  VatReturnFile::payload() */
    public function render(array $payload): string;
}
