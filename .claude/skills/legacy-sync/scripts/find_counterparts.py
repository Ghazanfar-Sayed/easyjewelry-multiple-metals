#!/usr/bin/env python3
"""List the Laravel files that port a legacy file — Classic UI and Filament mirrors.

Usage (from the project root):
    find_counterparts.py branch.php invoice.php includes/header.php modals/modaladditem.php ajax/ajaxedit.php

For each legacy file it prints
  * the Classic port (Pages / Modals controller + Blade view, AjaxController method,
    or the known home of an includes/ file) and whether each path exists;
  * every Filament / print file that names the legacy file ("Filament replacement for
    branch.php", "legacy viewbills.php", ...) — those are the mirrors to update too.
"""

import re
import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parents[4]

# includes/*.php have no 1:1 file; this is where their code lives now (README "Where things live").
INCLUDES = {
    'header.php': ['resources/views/layouts/app.blade.php', 'resources/views/partials/global-modals.blade.php'],
    'footer.php': ['resources/views/layouts/app.blade.php'],
    'features.php': ['app/Support/helpers.php'],
    'cdns.php': ['resources/views/partials/cdns.blade.php'],
    'preloader.php': ['resources/views/partials/preloader.blade.php'],
    'partybalance.php': ['resources/views/partials/partybalance.blade.php'],
    'barcodeprintingsetup.php': ['resources/views/partials/barcodeprintingsetup.blade.php'],
    'invoiceaudit.php': ['app/Services/InvoiceAuditService.php'],
    'backup.php': ['app/Services/BackupService.php'],
    'shopifysync.php': ['app/Services/ShopifyService.php'],
    'deletetokenauth.php': ['app/Http/Middleware/Housekeeping.php'],
    'branchlimit.php': ['app/Http/Middleware/Housekeeping.php'],
}

MIRROR_DIRS = [
    'app/Filament',
    'app/Http/Controllers/Print',
    'resources/views/filament',
    'resources/views/print',
    'app/Services',
]


def classic(legacy: str) -> list[str]:
    parts = legacy.replace('\\', '/').split('/')
    name = parts[-1]
    stem = name[:-4] if name.endswith('.php') else name
    folder = parts[-2] if len(parts) > 1 else ''
    studly = stem[:1].upper() + stem[1:]

    if folder == 'includes' or (folder == '' and name in INCLUDES and not (ROOT / f'resources/views/pages/{stem}.blade.php').exists()):
        return INCLUDES.get(name, [f'(no known home for includes/{name} — grep app/ and resources/views/)'])
    if folder == 'modals':
        return [f'app/Http/Controllers/Modals/{studly}Controller.php', f'resources/views/modals/{stem}.blade.php']
    if folder == 'ajax':
        return [f'app/Http/Controllers/Ajax/AjaxController.php::{stem}()']

    return [f'app/Http/Controllers/Pages/{studly}Controller.php', f'resources/views/pages/{stem}.blade.php']


def mirrors(legacy: str) -> list[tuple[str, int, str]]:
    name = legacy.replace('\\', '/').split('/')[-1]
    pattern = re.compile(r'(?<![\w/.-])' + re.escape(name) + r'(?![\w])')
    hits = []
    for folder in MIRROR_DIRS:
        base = ROOT / folder
        if not base.exists():
            continue
        for path in sorted(base.rglob('*.php')):
            try:
                for number, line in enumerate(path.read_text(encoding='utf-8', errors='replace').splitlines(), 1):
                    if pattern.search(line):
                        hits.append((str(path.relative_to(ROOT)).replace('\\', '/'), number, line.strip()[:110]))
                        break
            except OSError:
                pass
    return hits


def main() -> int:
    sys.stdout.reconfigure(encoding='utf-8', errors='replace')

    if len(sys.argv) < 2:
        print(__doc__)
        return 2

    for legacy in sys.argv[1:]:
        print(f'=== {legacy}')
        print('  Classic:')
        for target in classic(legacy):
            path = target.split('::')[0]
            mark = 'ok ' if (ROOT / path).exists() else '-- '
            print(f'    {mark}{target}')
        found = mirrors(legacy)
        print('  Mentioned in (Filament / print / services — check each is a mirror to update):')
        if not found:
            print('    (none — the Filament side may use another name; grep the page title)')
        for path, number, line in found:
            print(f'    {path}:{number}  {line}')
        print()
    return 0


if __name__ == '__main__':
    sys.exit(main())
