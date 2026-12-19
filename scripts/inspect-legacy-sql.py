"""Print SQL backup schema metadata without exposing customer values."""
import gzip
import re
import sys

path = sys.argv[1]
current = None
columns = {}
inserts = {}
with gzip.open(path, 'rt', encoding='utf-8', errors='replace') as backup:
    for line in backup:
        start = re.match(r'CREATE TABLE `([^`]+)`', line)
        if start:
            current = start.group(1)
            columns.setdefault(current, [])
            continue
        if current:
            field = re.match(r'\s*`([^`]+)`\s+', line)
            if field:
                columns[current].append(field.group(1))
            if line.startswith(') ENGINE='):
                current = None
        insert = re.match(r'INSERT INTO `([^`]+)`', line)
        if insert:
            name = insert.group(1)
            inserts[name] = inserts.get(name, 0) + 1

for name in sorted(columns):
    if any(word in name.lower() for word in ('user', 'customer', 'order', 'payment', 'woocommerce')):
        print(f'{name}: {len(columns[name])} columns; {inserts.get(name, 0)} insert statements')
        if any(word in name.lower() for word in ('user', 'customer', 'order')):
            print('  fields:', ', '.join(columns[name]))
