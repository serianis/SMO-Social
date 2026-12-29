"""Fail closed on any Plugin Check diagnostic in the production ZIP."""
from collections import Counter
import os
from pathlib import Path
import sys

report = Path(sys.argv[1]).read_text()
counts = Counter()
rules = Counter()
current = ''
for line in report.splitlines():
    if line.startswith('FILE: '):
        current = line[6:].strip()
    fields = line.split('\t')
    if len(fields) >= 5 and fields[2] in ('ERROR', 'WARNING'):
        counts[fields[2]] += 1
        rules[fields[3]] += 1
        print('PCP', current, *fields[:5], sep='\t')
if not counts and not report.strip().startswith('Success:'):
    sys.exit('Unrecognized Plugin Check output. See the attached report.')
summary = f"Plugin Check found {counts['ERROR']} errors and {counts['WARNING']} warnings in the distribution."
print(summary)
with open(os.environ['GITHUB_STEP_SUMMARY'], 'a') as out:
    print(summary, file=out)
    for rule, total in rules.most_common():
        print(f'- {rule} ({total})', file=out)
if counts:
    sys.exit(1)
