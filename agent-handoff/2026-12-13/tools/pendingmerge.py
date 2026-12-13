import re,sys,json
p=sys.argv[1]; s=open(p).read()
def inter(m):
    o=m.group(1).splitlines(); t=m.group(2).splitlines()
    return ''.join(l+'\n' for l in o if l in t)
s=re.sub(r'<<<<<<< [^\n]*\n(.*?)=======\n(.*?)>>>>>>> [^\n]*\n', inter, s, flags=re.S)
s=re.sub(r",(\s*\n\s*})", r"\1", s)
open(p,"w").write(s); json.load(open(p))
