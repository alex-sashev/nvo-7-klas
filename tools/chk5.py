# chk5.py ansfile checks : checks lines "num|part|lhs|op|rhs" (python, var x, use F() for fractions)
import sys,re
from fractions import Fraction as F
A={}
for l in open(sys.argv[1],encoding='utf-8'):
    n,a=l.rstrip('\n').split('¶',1);A[n]=a
def val(s):
    s=s.replace('–','-').replace(',','.').replace('3⁵','243').replace('2¹⁰','1024').strip()
    m=re.fullmatch(r'(-?)(\d+) (\d+)/(\d+)',s)
    if m: v=int(m[2])+F(int(m[3]),int(m[4])); return -v if m[1] else v
    return F(s) if '/' not in s else F(s.split('/')[0])/F(s.split('/')[1])
def parts(a):
    d={};cur=''
    for seg in re.split(r'(?:^|; |\s)(?=[абвгд]\) )',a):
        m=re.match(r'([абвгд])\) (.*)',seg.strip())
        if m: d[m[1]]=m[2].strip('; ')
        elif seg.strip(): d['']=seg.strip('; ')
    return d
bad=0
for l in open(sys.argv[2],encoding='utf-8'):
    if not l.strip(): continue
    n,p,lhs,op,rhs=l.rstrip('\n').split('|')
    f=lambda x: eval(lhs,{'F':F},{'x':F(x),'y':F(x),'z':F(x)})-eval(rhs,{'F':F},{'x':F(x),'y':F(x),'z':F(x)})
    a=f(1)-f(0);b=f(0)
    if f(2)-f(1)!=a or f(-3)!=b-3*a: print('NONLIN',n,p);bad+=1;continue
    if a==0:
        ok=eval(f'{b}{op}0');exp='всяко' if ok else 'няма'
        got=parts(A.get(n,'')).get(p,'')
        if (exp=='всяко')!=('всяко' in got): print('BAD',n,p,got,exp);bad+=1
        continue
    r=-b/a;o=op if a>0 else {'<':'>','>':'<','<=':'>=','>=':'<='}[op]
    o={'<=':'≤','>=':'≥'}.get(o,o)
    got=parts(A.get(n,'')).get(p,'')
    m=re.match(r'[a-z] ([<>≤≥]) (.+)',got)
    if not m or m[1]!=o or val(m[2])!=r: print('BAD',n,p,'key:',got,'calc:',o,r);bad+=1
print('bad',bad)
