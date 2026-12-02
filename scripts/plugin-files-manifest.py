#!/usr/bin/env python3
"""Scrive .twc-files.json (impronte SHA-256 dei file) in ogni plugin pubblicato con il Core.
Il TPS Plugin Runtime rifiuta di caricare un plugin i cui file non coincidono con questo elenco.
Uso: python3 scripts/plugin-files-manifest.py <cartella plugins pubblicata>"""
import hashlib, json, os, sys
root = sys.argv[1]
for pid in sorted(os.listdir(root)):
    d = os.path.join(root, pid)
    if not os.path.isfile(os.path.join(d, 'twc-plugin.json')):
        continue
    files = {}
    for base, dirs, names in os.walk(d):
        for n in names:
            p = os.path.join(base, n)
            if os.path.islink(p):
                sys.exit(f'collegamento simbolico non ammesso: {p}')
            rel = os.path.relpath(p, d).replace(os.sep, '/')
            if rel in ('.twc-files.json', '.twc-state.json'):
                continue
            files[rel] = hashlib.sha256(open(p, 'rb').read()).hexdigest()
    with open(os.path.join(d, '.twc-files.json'), 'w') as f:
        json.dump({'files': dict(sorted(files.items()))}, f)
    print(f'{pid}: {len(files)} file')
