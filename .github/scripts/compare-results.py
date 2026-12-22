#!/usr/bin/env python3
"""Compare the integration test results of PostgreSQL with the MariaDB baseline.

Reads <db>-<chunk>.events.txt (phpunit --log-events-text) from a directory and prints a Markdown report. Exit code 1
when a test fails only on PostgreSQL, or when a chunk did not finish on either database.
"""
import collections
import pathlib
import re
import sys

OUTCOME = re.compile(r'^Test (Passed|Errored|Failed|Skipped|Marked Incomplete) \((.*)\)$')
BAD = ('Failed', 'Errored')


def read(path):
    """Return ({test: outcome}, {test: first message line}, whether phpunit finished)."""
    outcomes, messages, finished = {}, {}, False
    if not path.exists():
        return outcomes, messages, finished
    failed = None
    for line in path.read_text(errors='replace').splitlines():
        if failed and line.strip():
            messages.setdefault(failed, line.strip())
            failed = None
        finished = finished or line.startswith('Test Runner Execution Finished')
        match = OUTCOME.match(line)
        # A test can pass and then fail in a later check: the bad outcome counts
        if match and outcomes.get(match[2]) not in BAD:
            outcomes[match[2]] = match[1]
            failed = match[2] if match[1] in BAD else None
    return outcomes, messages, finished


def cell(text):
    return text.replace('|', '\\|').replace('`', "'")[:200]


def main(directory):
    root = pathlib.Path(directory)
    chunks = sorted({re.sub(r'^(pgsql|mysql)-|\.events\.txt$', '', p.name) for p in root.glob('*.events.txt')})
    if not chunks:
        print('No results found.')
        return 1
    pg_only, both, unknown, my_only, unfinished = [], [], [], [], []
    print('| Chunk | PG tests | MariaDB tests | PG-only failures | Fail on both | Finished |\n|---|---|---|---|---|---|')
    for chunk in chunks:
        pg, messages, pg_done = read(root / f'pgsql-{chunk}.events.txt')
        my, _, my_done = read(root / f'mysql-{chunk}.events.txt')
        row = collections.Counter()
        for test, outcome in pg.items():
            if outcome in BAD:
                kind = 'both' if my.get(test) in BAD else 'pg_only' if my.get(test) == 'Passed' else 'unknown'
                {'both': both, 'pg_only': pg_only, 'unknown': unknown}[kind].append((test, messages.get(test, '')))
                row[kind] += 1
        my_only += [(t, '') for t, o in my.items() if o in BAD and pg.get(t) == 'Passed']
        missing = [name for name, done in (('PG', pg_done), ('MariaDB', my_done)) if not done]
        unfinished += [f'{chunk} ({name})' for name in missing]
        finished = 'no: ' + ', '.join(missing) if missing else 'yes'
        print(f"| {chunk} | {len(pg)} | {len(my)} | {row['pg_only']} | {row['both']} | {finished} |")
    for title, tests in (('Fail only on PostgreSQL', pg_only), ('Fail on both', both),
                         ('Fail on PostgreSQL, no MariaDB result', unknown), ('Fail only on MariaDB', my_only)):
        if tests:
            print(f'\n### {title}: {len(tests)}\n\n| Test | Message |\n|---|---|')
            for test, message in tests:
                print(f'| `{cell(test)}` | {cell(message)} |')
    if unfinished:
        print('\n**Stopped early, the rest of the chunk did not run:** ' + ', '.join(unfinished))
    return 1 if pg_only or unfinished else 0


if __name__ == '__main__':
    sys.exit(main(sys.argv[1]))
