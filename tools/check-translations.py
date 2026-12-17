"""Verify catalog coverage, formatting placeholders, plural rules, and compiled artifacts."""
import ast
import gettext
import re
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]


def entries(path):
    result, entry, field = [], {}, None
    for line in path.read_text().splitlines() + ['']:
        if not line:
            if 'msgid' in entry:
                result.append(entry)
            entry, field = {}, None
        elif line.startswith('"') and field:
            entry[field] += ast.literal_eval(line)
        elif line.startswith('#'):
            if 'fuzzy' in line:
                raise AssertionError(f'{path}: fuzzy translation')
        else:
            match = re.match(r'(msgctxt|msgid_plural|msgid|msgstr(?:\[\d+\])?) (".*")', line)
            if match:
                field = match[1]
                entry[field] = ast.literal_eval(match[2])
    return result


def key(entry):
    return (entry.get('msgctxt', ''), entry['msgid'])


def placeholders(value):
    # Match '%%' first so an escaped percent sign is skipped, not read as the start of '% o'.
    found = re.findall(r'%%|%(?:\d+\$)?[-+0 #]*(?:\d+)?(?:\.\d+)?[bcdeEfFgGosuxX]', value)
    return sorted(token for token in found if token != '%%')


for domain in ('eventexpo', 'ultimate-member'):
    po = ROOT / 'languages' / f'{domain}-bs_BA.po'
    catalog = entries(po)
    if domain == 'eventexpo':
        template = entries(ROOT / 'languages/eventexpo.pot')
        assert {key(e) for e in template} == {key(e) for e in catalog}, 'POT and PO differ; run wp i18n update-po'
    with po.with_suffix('.mo').open('rb') as source:
        compiled = gettext.GNUTranslations(source)
    assert [compiled.plural(n) for n in (1, 2, 5, 11, 21, 22, 25)] == [0, 1, 2, 2, 0, 1, 2]
    for entry in catalog:
        source = entry['msgid']
        if not source:
            continue
        msgkey = (entry['msgctxt'] + '\x04' if 'msgctxt' in entry else '') + source
        if 'msgid_plural' in entry:
            values = [entry[f'msgstr[{i}]'] for i in range(3)]
            assert placeholders(source) == placeholders(entry['msgid_plural']), source
            for i, value in enumerate(values):
                assert value and placeholders(value) == placeholders(source), f'{domain}: {source}'
                assert compiled._catalog.get((msgkey, i)) == value, f'{domain}: stale MO: {source}'
        else:
            value = entry['msgstr']
            assert value and placeholders(value) == placeholders(source), f'{domain}: {source}'
            assert compiled._catalog.get(msgkey) == value, f'{domain}: stale MO: {source}'
    print(f'PASS: {domain}: {len(catalog)-1} messages, complete compiled catalog and Bosnian plurals')
