#!/usr/bin/env python3
"""Mark a merged remediation batch in docs/08-EXECUTION.md and docs/STATUS.md.

Usage: markmerged.py BATCH PR SQUASH HEAD BRANCH [DATE]
  BATCH  the batch label as in the rows, e.g. 4, 6a, 7a
"""
import sys

batch, pr, squash, head, branch = sys.argv[1:6]
date = sys.argv[6] if len(sys.argv) > 6 else '2026-12-13'
url = f'https://github.com/yusufarst/latansajogja/pull/{pr}'


def cells(line):
    return line.split('|')


p = 'docs/08-EXECUTION.md'
lines = open(p).read().split('\n')
hit = 0
for i, l in enumerate(lines):
    c = cells(l)
    if len(c) > 5 and c[1].strip() == f'Remediation batch {batch}':
        c[2] = f' [#{pr}]({url}) (`{branch}`) '
        c[3] = f' {date}, squash `{squash}` '
        c[4] = f' CI `gate` on the exact head `{head}` '
        lines[i] = '|'.join(c)
        hit += 1
open(p, 'w').write('\n'.join(lines))
print(p, hit)

p = 'docs/STATUS.md'
lines = open(p).read().split('\n')
hit = 0
for i, l in enumerate(lines):
    c = cells(l)
    if len(c) > 4 and c[1].strip().startswith(f'{batch} — '):
        c[3] = f' **merged** ([#{pr}]({url}), squash `{squash}`, {date}; `gate` hijau pada head `{head}`) '
        lines[i] = '|'.join(c)
        hit += 1
open(p, 'w').write('\n'.join(lines))
print(p, hit)
