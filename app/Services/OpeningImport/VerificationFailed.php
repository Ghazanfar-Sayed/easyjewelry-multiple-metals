<?php

namespace App\Services\OpeningImport;

use RuntimeException;

/** The imported parties do not read back as the file: thrown inside the import's transaction so it rolls back. */
final class VerificationFailed extends RuntimeException
{
    /** @param  array<string, mixed>  $verify  PartyImporter::verify() */
    public function __construct(public readonly array $verify)
    {
        parent::__construct('The imported parties do not read back as the file: '.implode(' ', array_slice($verify['mismatches'] ?: ['totals differ'], 0, 5)));
    }
}
