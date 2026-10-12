#!/usr/bin/env python3
"""Format-insensitive diff between two versions of a legacy PHP file.

Uploaded legacy files are often reformatted (blank lines added, one statement split
over many lines, banner comments, ```php fences around the whole file), which makes a
plain `diff` useless. This script normalises both versions into comparable "units"
(roughly one PHP/JS statement or one HTML tag run each) and prints a unified diff of
those units, so only real changes show up.

Usage:
    legacy_diff.py OLD NEW [--context 2] [--keep-comments] [--legacy-root ../ej]

OLD / NEW are either a file path or  git:<ref>:<path inside the legacy repo>
(read with `git -C <legacy-root> show <ref>:<path>`), e.g.

    legacy_diff.py git:HEAD:viewbills.php  <scratch>/legacy-new/viewbills.php
    legacy_diff.py git:HEAD:includes/header.php  <scratch>/legacy-new/header.php
    legacy_diff.py git:d7e9530:branch.php  git:HEAD:branch.php      # new code committed in ../ej

Exit code: 0 = no differences after normalisation, 1 = differences, 2 = error.
"""

import argparse
import difflib
import re
import subprocess
import sys
from pathlib import Path

# <project>/.claude/skills/legacy-sync/scripts/legacy_diff.py -> <project>/../ej
DEFAULT_LEGACY_ROOT = Path(__file__).resolve().parents[4].parent / 'ej'


def read_source(spec: str, legacy_root: Path) -> str:
    if spec.startswith('git:'):
        try:
            _, ref, path = spec.split(':', 2)
        except ValueError:
            sys.exit(f'bad git spec {spec!r}; expected git:<ref>:<path>')
        result = subprocess.run(
            ['git', '-C', str(legacy_root), 'show', f'{ref}:{path}'],
            capture_output=True,
        )
        if result.returncode != 0:
            sys.stderr.write(result.stderr.decode('utf-8', 'replace'))
            sys.exit(2)
        return result.stdout.decode('utf-8', 'replace')

    return Path(spec).read_text(encoding='utf-8', errors='replace')


def strip_comments(text: str) -> str:
    text = re.sub(r'/\*.*?\*/', ' ', text, flags=re.S)          # /* ... */ (PHP, JS, CSS)
    text = re.sub(r'<!--.*?-->', ' ', text, flags=re.S)         # <!-- ... -->
    text = re.sub(r'(?m)^\s*//.*$', ' ', text)                  # whole-line // comments only (keeps https://)
    text = re.sub(r'(?m)^\s*#(?!\w*\s*\().*$', ' ', text)       # whole-line # comments
    return text


def normalise(text: str, keep_comments: bool) -> list[str]:
    # markdown fences around a pasted file
    text = '\n'.join(line for line in text.splitlines() if not re.match(r'^\s*```', line))

    if not keep_comments:
        text = strip_comments(text)

    text = re.sub(r'\s+', ' ', text)
    # spacing around punctuation is formatting, not behaviour
    text = re.sub(r'\s*([(){}\[\];,=<>.:!?+\-*/&|"\'])\s*', r'\1', text)
    text = text.replace('</br>', '<br>')

    # one unit per statement / block edge / tag run
    text = re.sub(r'([;{}])', r'\1\n', text)
    text = re.sub(r'>(?=<)', '>\n', text)
    text = re.sub(r'(<\?php|\?>)', r'\n\1\n', text)

    return [unit.strip() for unit in text.split('\n') if unit.strip()]


def main() -> int:
    parser = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    parser.add_argument('old')
    parser.add_argument('new')
    parser.add_argument('--context', type=int, default=2, help='unchanged units shown around each change')
    parser.add_argument('--keep-comments', action='store_true', help='compare comments too')
    parser.add_argument('--legacy-root', type=Path, default=DEFAULT_LEGACY_ROOT)
    args = parser.parse_args()

    old_units = normalise(read_source(args.old, args.legacy_root), args.keep_comments)
    new_units = normalise(read_source(args.new, args.legacy_root), args.keep_comments)

    diff = list(difflib.unified_diff(old_units, new_units, args.old, args.new, n=args.context, lineterm=''))

    if not diff:
        print('No differences after normalisation.')
        return 0

    sys.stdout.reconfigure(encoding='utf-8', errors='replace')
    for line in diff:
        print(line)

    sys.stdout.flush()
    removed = sum(1 for line in diff if line.startswith('-') and not line.startswith('---'))
    added = sum(1 for line in diff if line.startswith('+') and not line.startswith('+++'))
    print(f'\n# {removed} unit(s) only in OLD, {added} unit(s) only in NEW', file=sys.stderr)
    return 1


if __name__ == '__main__':
    sys.exit(main())
