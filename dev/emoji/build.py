#!/usr/bin/env python3
"""Build js/dolitalk-emoji.json, the emojis of the picker of DoliTalk.

Source: emoji-test.txt of Unicode (Debian package unicode-data: /usr/share/unicode/emoji/emoji-test.txt), for the
groups, the order and the English names; keywords.txt for the words in fr, de, it, es.

Kept: fully-qualified emojis up to Emoji 13.0 (drawn by Windows 10 too), without the skin tones (the default yellow
one), without the gendered variants (the neutral person stays), and only the flags listed in keywords.txt.

    python3 dev/emoji/build.py [path of emoji-test.txt]
"""
import json
import os
import re
import sys

HERE = os.path.dirname(os.path.abspath(__file__))
OUT = os.path.join(HERE, '..', '..', 'js', 'dolitalk-emoji.json')
SOURCE = sys.argv[1] if len(sys.argv) > 1 else '/usr/share/unicode/emoji/emoji-test.txt'
MAX_VERSION = 13.0
GROUPS = {
    'Smileys & Emotion': 'smileys',
    'People & Body': 'people',
    'Animals & Nature': 'nature',
    'Food & Drink': 'food',
    'Travel & Places': 'travel',
    'Activities': 'activities',
    'Objects': 'objects',
    'Symbols': 'symbols',
    'Flags': 'flags',
}
EXCLUDED = {'🖕'}
SKIN = {'1F3FB', '1F3FC', '1F3FD', '1F3FE', '1F3FF'}
GENDERED = re.compile(r'\b(man|woman|men|women|boy|girl|prince|princess|king|queen|santa claus|mrs\. claus|'
                      r'old man|old woman|family)\b', re.I)


def read_keywords():
    words = {}
    with open(os.path.join(HERE, 'keywords.txt'), encoding='utf-8') as f:
        for line in f:
            line = line.strip()
            if not line or line.startswith('#'):
                continue
            parts = [p.strip() for p in line.split('|')]
            if len(parts) != 5:
                sys.exit('Bad line in keywords.txt: ' + line)
            words[parts[0]] = parts[1:]
    return words


def main():
    words = read_keywords()
    groups = []
    current = None
    seen = set()
    with open(SOURCE, encoding='utf-8') as f:
        for line in f:
            if line.startswith('# group:'):
                name = line.split(':', 1)[1].strip()
                current = None
                if name in GROUPS:
                    current = {'id': GROUPS[name], 'items': []}
                    groups.append(current)
                continue
            m = re.match(r'^([0-9A-F ]+);\s*fully-qualified\s*#\s*(\S+)\s+E(\d+\.\d+)\s+(.*)$', line)
            if not m or current is None:
                continue
            cps, char, version, name = m.group(1).split(), m.group(2), float(m.group(3)), m.group(4).strip()
            if version > MAX_VERSION or SKIN & set(cps) or char in EXCLUDED:
                continue
            if current['id'] == 'flags' and char not in words and name not in ('chequered flag', 'triangular flag', 'white flag'):
                continue
            if current['id'] in ('people', 'smileys') and (GENDERED.search(name) or '2640' in cps or '2642' in cps):
                continue
            item = [char, name.replace('flag: ', '')]
            if char in words:
                item += words[char]
            while len(item) > 2 and item[-1] == '':
                item.pop()
            current['items'].append(item)
            seen.add(char)
    missing = [c for c in words if c not in seen]
    if missing:
        print('Not kept (newer than Emoji %.1f or unknown): %s' % (MAX_VERSION, ' '.join(missing)), file=sys.stderr)
    data = {'v': 1, 'groups': groups}
    with open(OUT, 'w', encoding='utf-8') as f:
        json.dump(data, f, ensure_ascii=False, separators=(',', ':'))
        f.write('\n')
    print('%d emojis, %d with words, %d bytes' % (sum(len(g['items']) for g in groups), len(seen & set(words)), os.path.getsize(OUT)))


if __name__ == '__main__':
    main()
