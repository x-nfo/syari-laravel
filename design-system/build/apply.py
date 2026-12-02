#!/usr/bin/env python3
"""Build the Karima design system file from build/plan.json."""

import json
import os
import sys
import time

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from fig import Fig

HERE = os.path.dirname(os.path.abspath(__file__))
DS = os.path.dirname(HERE)
ROOT = os.path.dirname(DS)
OUT = os.path.join(DS, 'karima-design-system.figcraft')
PREVIEWS = os.path.join(DS, 'previews')

with open(os.path.join(HERE, 'plan.json')) as fh:
    PLAN = json.load(fh)


def resolve(value, ids):
    if isinstance(value, dict):
        if '__set' in value:
            key = value['__set']
            if key not in ids:
                raise KeyError(f'unknown component ref {key}')
            return ids[key]
        return {k: resolve(v, ids) for k, v in value.items()}
    if isinstance(value, list):
        return [resolve(v, ids) for v in value]
    return value


def run_batch(fig, label, commands):
    t0 = time.time()
    res = fig.tool('batch', commands=commands, label=label)
    if not isinstance(res, list):
        raise RuntimeError(f'{label}: unexpected batch result {str(res)[:500]}')
    if len(res) != len(commands):
        raise RuntimeError(f'{label}: {len(res)} results for {len(commands)} commands')
    print(f'  {label}: {len(commands)} commands in {time.time() - t0:.1f}s')
    return res


def main():
    os.makedirs(PREVIEWS, exist_ok=True)
    fig = Fig()
    ids = {}
    previews = []
    started = time.time()
    try:
        fig.tool('run_command', command='file.new', params={'name': PLAN['file']})
        pages = fig.tool('run_command', command='page.list', params={})
        if isinstance(pages, dict):
            pages = pages['pages']
        page_ids = {}
        first = pages[0]
        page_ids[PLAN['pages'][0]['name']] = first['id']
        fig.tool('run_command', command='page.rename', params={'id': first['id'], 'name': PLAN['pages'][0]['name']})
        for p in PLAN['pages'][1:]:
            r = fig.tool('run_command', command='page.add', params={'name': p['name']})
            page_ids[p['name']] = r['id']
        for p in PLAN['pages']:
            fig.tool('run_command', command='page.select', params={'id': page_ids[p['name']]})
            fig.tool('run_command', command='page.setBackground', params={'id': page_ids[p['name']], 'color': p['background']})
        print(f'pages: {list(page_ids)}')

        print('tokens')
        run_batch(fig, PLAN['tokens']['label'], PLAN['tokens']['commands'])

        print('library')
        fig.tool('run_command', command='page.select', params={'id': page_ids[PLAN['library']['page']]})
        res = run_batch(fig, PLAN['library']['label'], PLAN['library']['commands'])
        for cmd, r in zip(PLAN['library']['commands'], res):
            name = cmd.get('as')
            if name and isinstance(r, dict) and 'id' in r:
                ids[name] = r['id']
        print(f'  components: {len(ids)} named ids')

        for batch in PLAN['batches']:
            print(batch['label'])
            fig.tool('run_command', command='page.select', params={'id': page_ids[batch['page']]})
            cmds = resolve(batch['commands'], ids)
            res = run_batch(fig, batch['label'], cmds)
            if batch.get('preview') and res and isinstance(res[0], dict):
                previews.append((res[0]['id'], batch['preview']))

        print('save')
        fig.tool('run_command', command='file.save', params={'path': OUT})

        if '--no-previews' not in sys.argv:
            print('previews')
            for board_id, spec in previews:
                path = os.path.join(PREVIEWS, spec['file'])
                fig.tool('run_command', command='file.export', params={
                    'ids': [board_id], 'format': 'png', 'path': path,
                    'scale': spec.get('scale', 1),
                })
                print('  ', spec['file'])
            for name, filename, scale in PLAN['libraryPreviews']:
                if name not in ids:
                    print('  skip', name)
                    continue
                path = os.path.join(PREVIEWS, filename)
                fig.tool('run_command', command='file.export', params={
                    'ids': [ids[name]], 'format': 'png', 'path': path, 'scale': scale,
                })
                print('  ', filename)

        print('variables css')
        fig.tool('run_command', command='variable.export', params={
            'format': 'css', 'path': os.path.join(DS, 'tokens.figcraft.css'),
        })

        print('code connect')
        fig.tool('run_command', command='page.select', params={'id': page_ids['90 · Library']})
        links = [
            ('Button / Karima', 'react', '@/components/storefront/karima-button', 'KarimaButton',
             '<KarimaButton variant="{Style == \'Outline\' ? \'outline\' : \'primary\'}">{Label}</KarimaButton>'),
            ('Product Card / Karima', 'react', '@/components/storefront/product-card', 'ProductCard',
             '<ProductCard product={product} locale={locale} />'),
            ('Collection Card / Karima', 'react', '@/components/storefront/collection-card', 'CollectionCard',
             '<CollectionCard collection={collection} locale={locale} />'),
        ]
        for name, lang, import_path, comp_name, template in links:
            found = fig.tool('run_command', command='node.find', params={'name': name, 'limit': 1})
            if not found.get('ids'):
                print('  skip', name)
                continue
            fig.tool('run_command', command='codeConnect.set', params={
                'id': found['ids'][0], 'language': lang, 'importPath': import_path,
                'name': comp_name, 'template': template,
            })
            print('  ', name, '→', comp_name)
        fig.tool('run_command', command='codeConnect.export', params={
            'path': os.path.join(DS, 'figcraft.connect.json'),
        })
        print(f'done in {time.time() - started:.1f}s')
    finally:
        fig.close()


if __name__ == '__main__':
    main()