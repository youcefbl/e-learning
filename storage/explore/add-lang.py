#!/usr/bin/env python3
"""Adds backend translations: add-lang.py '{"ar": {...}, "fr": {...}}' (JSON on argv[1])."""
import json, sys
for loc, items in json.loads(sys.argv[1]).items():
    p = f'lang/{loc}.json'
    d = json.load(open(p))
    d.update(items)
    open(p, 'w').write(json.dumps(d, ensure_ascii=False, indent=4) + '\n')
