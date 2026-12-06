# fill.py ansfile src out : lines "key¶page¶text" (+optional ¶=¶hint) -> answers from book, else no-answer note
import sys
A={}
for l in open(sys.argv[1],encoding='utf-8'):
    l=l.rstrip('\n')
    if '¶' in l: n,a=l.split('¶',1); A[n]=a
out=[]
for l in open(sys.argv[2],encoding='utf-8'):
    l=l.rstrip('\n')
    if not l: continue
    p=l.split('¶'); n=p[0].split('.')[1]
    hint=p[4] if len(p)>4 else ''
    if n in A:
        ans=A[n]+(' ('+hint+')' if hint else '')
        import re
        lt=[c for c in 'абвгд' if re.search(r'(^|[\s.;:?])'+c+r'\)',p[2])]
        la=[c for c in 'абвгд' if re.search(r'(^|[\s.;])'+c+r'\)',' '+A[n])]
        miss=[c+')' for c in lt if c not in la] if la else []
        if miss: ans+=' (за '+', '.join(miss)+' в помагалото няма отговор)'
    else: ans='в помагалото няма отговор'+(' – '+hint if hint else '')
    out.append('¶'.join(p[:3]+['=',ans]))
open(sys.argv[3],'w',encoding='utf-8').write('\n'.join(out)+'\n')
print(len(out),'missing:',[l.split('¶')[0] for l in out if 'няма отговор' in l])
