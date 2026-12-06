import json,sys,re
from fractions import Fraction as F
def nums(s):
    s=s.replace(',','.').replace('–','-')
    out=set()
    for m in re.finditer(r'(-?)(\d+(?:\.\d+)?)(?: (\d+)/(\d+))?(?:/(\d+))?',s):
        sg,a,b,c,den=m.groups();v=F(a)
        if b: v+=F(int(b),int(c))
        if den: v=F(a)/int(den)
        out.add(-v if sg else v)
    return out
d=json.load(open(sys.argv[1]));book=dict(x.split(':',1) for x in sys.argv[2].split('|') if x)
bad=0
for t in d:
    n=t['key'].split('.')[1]
    if n in book:
        a=t['_ans'];b=book[n]
        word=lambda s:('няма' in s, 'всяко' in s)
        ok=(word(a)==word(b)) and (nums(a)==nums(b) or word(a)!=(False,False))
        if not ok: bad+=1;print(n,'DIFF',a,'| book',b)
print('checked',len([t for t in d if t['key'].split('.')[1] in book]),'diffs',bad)
