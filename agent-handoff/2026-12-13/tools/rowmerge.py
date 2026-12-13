#!/usr/bin/env python3
"""Resolve merge-conflict hunks in markdown files row by row.

Usage: rowmerge.py FILE...

For each conflict hunk (ours = HEAD = the PR branch, theirs = main):
- table rows (lines starting with '|') are keyed by their first cell;
  a key present in theirs takes theirs' line (main is newer for shared rows),
  rows only in ours keep their place, rows only in theirs are inserted after the
  preceding theirs row.
- other lines: theirs' lines win, ours-only non-table lines are dropped and
  printed to stderr for manual review.
"""
import re
import subprocess
import sys

HUNK = re.compile(r'<<<<<<< [^\n]*\n(.*?)=======\n(.*?)>>>>>>> [^\n]*\n', re.S)


def key(line):
    if line.startswith('|'):
        return line.split('|')[1].strip()
    return None


def base_rows(name):
    try:
        text = subprocess.run(['git', 'show', f':1:{name}'], capture_output=True, text=True, check=True).stdout
    except Exception:
        return {}
    return {key(l): l for l in text.splitlines() if key(l) is not None}


BASE = {}


def merge(ours, theirs, name):
    o = ours.splitlines()
    t = theirs.splitlines()
    base = BASE.get(name, {})
    tkeys = {key(l): l for l in t if key(l) is not None}
    # Three-way per row: a row only one side changed keeps that side's version.
    for l in o:
        k = key(l)
        if k in tkeys and tkeys[k] != l:
            b = base.get(k)
            if b == tkeys[k]:
                tkeys[k] = l
            elif b != l:
                sys.stderr.write(f'{name}: BOTH CHANGED row {k}; kept main, review: ours={l[:120]}\n')
    okeys = {key(l) for l in o if key(l) is not None}
    if not any(key(l) for l in o + t):
        for l in o:
            if l not in t:
                sys.stderr.write(f'{name}: dropped ours line: {l[:160]}\n')
        return theirs
    result = []
    for l in o:
        k = key(l)
        if k is None:
            if l not in t:
                sys.stderr.write(f'{name}: dropped ours line: {l[:160]}\n')
            continue
        result.append(tkeys.get(k, l))
    prev = None
    for l in t:
        k = key(l)
        if k is None:
            if l not in result:
                result.append(l)
            continue
        if k not in okeys:
            if prev is None:
                result.insert(0, l)
            else:
                idx = next(i for i, r in enumerate(result) if key(r) == prev)
                result.insert(idx + 1, l)
        prev = k
    return '\n'.join(result) + '\n'


for name in sys.argv[1:]:
    BASE[name] = base_rows(name)
    s = open(name).read()
    s = HUNK.sub(lambda m: merge(m.group(1), m.group(2), name), s)
    open(name, 'w').write(s)
    if '<<<<<<<' in s or '>>>>>>>' in s:
        sys.stderr.write(f'{name}: markers remain\n')
