"""Summarize the full Plugin Check report and reject errors in the new components."""
from collections import Counter
import os
from pathlib import Path
import sys

report = Path(sys.argv[1]).read_text()
counts = Counter()
errors = []
files = {'AutoShare.php', 'Workspace.php', 'Importer.php', 'TokenStore.php',
         'Templates.php', 'Reports.php', 'Calendar.php', 'ContentImport.php'}
current = ''
for line in report.splitlines():
    if line.startswith('FILE: '):
        current = line[6:].strip()
    fields = line.split('\t')
    if len(fields) >= 5 and fields[2] in ('ERROR', 'WARNING'):
        counts[fields[2]] += 1
        if fields[2] == 'ERROR' and Path(current).name in files:
            errors.append(f'{current}:{fields[0]} {fields[3]} {fields[4]}')
if not counts and 'Success:' not in report:
    sys.exit('Unrecognized Plugin Check output. See the attached report.')
summary = f"Plugin Check found {counts['ERROR']} errors and {counts['WARNING']} warnings, including {len(errors)} errors in the new components."
print(summary)
with open(os.environ['GITHUB_STEP_SUMMARY'], 'a') as out:
    print(summary, file=out)
if errors:
    sys.exit('\n'.join(errors))
