import subprocess,sys
def sh(*a): return subprocess.run(a,capture_output=True,text=True).stdout
def rows(ref,f):
    out={}
    for l in sh('git','show',f'{ref}:{f}').splitlines():
        if l.startswith('|'): out[l.split('|')[1].strip()]=l
    return out
target=sys.argv[1]
heads={'b3':'0ee6e65','b4':'2342754','b5':'d0f5be3','b6a':'467e051','b6b':'b2feaeb','b6c':'3297054','b6d':'a16def7','b7':'f20961b'}
files=['docs/01-PRODUCT.md','docs/03-DATABASE.md','docs/04-UI-UX.md','docs/05-FLOWS.md','docs/06-TEST-SECURITY.md','docs/REQUIREMENTS-MATRIX.md','docs/ARCHITECTURE-DATA-MAP.md','docs/09-DOCUMENTS.md','docs/02-ARCHITECTURE.md','docs/07-DEPLOYMENT.md','docs/10-DATA-PROTECTION.md']
for name,h in heads.items():
    base=sh('git','merge-base',h,'d77f451').strip() if name!='b3' else 'd77f451'
    base=sh('git','merge-base',h,'origin/main').strip()
    for f in files:
        b=rows(base,f); x=rows(h,f); t=rows(target,f)
        for k,l in x.items():
            if b.get(k)!=l and t.get(k)!=l:
                print(f'{name} {f} [{k[:60]}] missing branch version' + (' (row absent)' if k not in t else ''))
