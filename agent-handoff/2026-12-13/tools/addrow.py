import sys
p='docs/STATUS.md'; after, row = sys.argv[1], sys.argv[2]
lines=open(p).read().split('\n')
if any(l.startswith(row.split('|')[1].join(['| ',''])) or l.split('|')[1:2]==row.split('|')[1:2] for l in lines if l.startswith('|')):
    print('exists'); sys.exit()
i=max(i for i,l in enumerate(lines) if l.startswith(f'| {after} — '))
lines.insert(i+1,row); open(p,'w').write('\n'.join(lines)); print('added')
