# Solve linear (or quadratic) one-variable equations exactly. Input lines: key|page|display text|python lhs|python rhs|var
import sys,json
from fractions import Fraction as F
def ev(e,v,x): return eval(e,{'F':F},{v:x})
def fmt(q):
    q=F(q)
    if q.denominator==1: return str(q.numerator)
    s='-' if q<0 else ''; q=abs(q); w=q.numerator//q.denominator; r=q-w
    frac=f'{r.numerator}/{r.denominator}'
    return s+(f'{w} {frac}' if w else frac)
def roots(f):
    a0,a1,a2=f(0),f(1),f(2)
    c=(a2-2*a1+a0)/2; b=a1-a0-c; d=a0
    if f(3)!=9*c+3*b+d or f(-5)!=25*c-5*b+d: raise ValueError('nonquad')
    if c==0:
        if b==0: return 'all' if d==0 else []
        return [-d/b]
    D=b*b-4*c*d
    if D<0: return []
    import math
    n,m=D.numerator,D.denominator; rn,rm=math.isqrt(n),math.isqrt(m)
    if rn*rn!=n or rm*rm!=m: raise ValueError('irr')
    sq=F(rn,rm); return sorted({(-b-sq)/(2*c),(-b+sq)/(2*c)})
def solve_abs(l,r,v):
    import itertools
    k=(l+r).count('abs(')
    real=lambda x: eval(l,{'F':F},{v:F(x)})-eval(r,{'F':F},{v:F(x)})
    sols=set()
    for sg in itertools.product([1,-1],repeat=k):
        def f(x,sg=sg):
            it=iter(sg*3)
            A=lambda e: next(it)*e
            return eval(l.replace('abs(','A('),{'F':F,'A':A},{v:F(x)})-eval(r.replace('abs(','A('),{'F':F,'A':A},{v:F(x)})
        rs=roots(f)
        if rs=='all': raise ValueError('interval')
        for x in rs:
            if real(x)==0: sols.add(x)
    sols=sorted(sols)
    return '; '.join(f'{v} = {fmt(x)}' for x in sols) if sols else 'няма решение'
def solset(l,r,v='x'):
    import itertools
    k=(l+r).count('abs(')
    real=lambda x: eval(l,{'F':F},{v:F(x)})-eval(r,{'F':F},{v:F(x)})
    sols=set()
    for sg in itertools.product([1,-1],repeat=k):
        def f(x,sg=sg):
            it=iter(sg*3)
            A=lambda e: next(it)*e
            return eval(l.replace('abs(','A('),{'F':F,'A':A},{v:F(x)})-eval(r.replace('abs(','A('),{'F':F,'A':A},{v:F(x)})
        rs=roots(f)
        if rs=='all': raise ValueError('interval')
        for x in rs:
            if real(x)==0: sols.add(x)
    return frozenset(sols)
def sfmt(S): return '{'+'; '.join(fmt(x) for x in sorted(S))+'}' if S else '∅ (няма корени)'
def solve(l,r,v):
    if 'abs(' in l+r: return solve_abs(l,r,v)
    f=lambda x: ev(l,v,F(x))-ev(r,v,F(x))
    a0,a1,a2,a3=f(0),f(1),f(2),f(3)
    c=(a2-2*a1+a0)/2; b=a1-a0-c; d=a0
    assert f(3)==9*c+3*b+d and f(-5)==25*c-5*b+d,'not quadratic'
    if c==0:
        if b==0: return 'всяко '+v+' (тъждество)' if d==0 else 'няма решение'
        return f'{v} = {fmt(-d/b)}'
    D=b*b-4*c*d
    if D<0: return 'няма решение'
    import math
    n,m=D.numerator,D.denominator; rn,rm=math.isqrt(n),math.isqrt(m)
    assert rn*rn==n and rm*rm==m,'irrational'
    sq=F(rn,rm); xs=sorted({(-b-sq)/(2*c),(-b+sq)/(2*c)})
    return ('; '.join(f'{v} = {fmt(x)}' for x in xs)) if len(xs)>1 else f'{v} = {fmt(xs[0])}'
out=[]
for line in open(sys.argv[1],encoding='utf-8'):
    line=line.rstrip('\n')
    if not line.strip() or line.startswith('#'): continue
    p=line.split('¶') if '¶' in line else line.split('|')
    key,page,text=p[0],int(p[1]),p[2]
    t={'key':key,'page':page,'text':text,'options':[]}
    if len(p)>=5 and p[3]=='=':
        t['_ans']=p[4]
    elif len(p)>=5 and p[3]=='EQ':
        a,b=[e.split('¦') for e in p[4].split('§')]
        A,B=solset(a[0],a[1]),solset(b[0],b[1])
        t['_ans']=('Да, еквивалентни са' if A==B else 'Не, не са еквивалентни')+f': първото има корени {sfmt(A)}, второто – {sfmt(B)}'
    elif len(p)>=6 and p[3]=='ME':
        L='АБВГД';eqs=[e.split('¦') for e in p[4].split('§')];opts=[e.split('¦') for e in p[5].split('§')]
        t['text']=text+'\n'+'\n'.join(f'({L[i]}) {e[0]}' for i,e in enumerate(eqs))+'\n'+'\n'.join(f'({i+1}) {o[0]}' for i,o in enumerate(opts))
        os_=[solset(o[1],o[2]) for o in opts];ans=[]
        for i,e in enumerate(eqs):
            S=solset(e[1],e[2]);ix=[j+1 for j,o in enumerate(os_) if o==S]
            ans.append(f'{L[i]} → ('+'), ('.join(map(str,ix))+')' if ix else f'{L[i]} → ? {sfmt(S)}')
        t['_ans']=', '.join(ans)
    elif len(p)>=6 and p[3]=='M':
        L='АБВГД';eqs=[e.split('¦') for e in p[4].split('§')];vals=[F(eval(v,{'F':F})) for v in p[5].split(',')]
        t['text']=text+'\n'+'\n'.join(f'({L[i]}) {e[0]}' for i,e in enumerate(eqs))+'\nЧисла: '+'; '.join(f'({i+1}) {fmt(v)}' for i,v in enumerate(vals))
        ans=[]
        for i,e in enumerate(eqs):
            r=solve(e[1],e[2],'x');ix=[j+1 for j,v in enumerate(vals) if r==f'x = {fmt(v)}' or (r.startswith('x = ') and f'x = {fmt(v)}' in r.split('; '))]
            ans.append(f'{L[i]} → ('+'), ('.join(map(str,ix))+')' if ix else f'{L[i]} → ? ({r})')
        t['_ans']=', '.join(ans)
    elif len(p)>=6 and p[3]:
        t['_ans']=solve(p[3],p[4],p[5])
    out.append(t)
json.dump(out,open(sys.argv[2],'w',encoding='utf-8'),ensure_ascii=False,indent=0)
print(len(out),'tasks;',sum('_ans' in t for t in out),'solved')
for t in out: print(t['key'],t.get('_ans'))
