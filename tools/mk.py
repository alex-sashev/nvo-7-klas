import json,sys
LVR={'1':[6,16,28,49],'2':[49,67,84,90],'3':[90,96,103,107],'4':[107,117,127,133],'5I':[133,137,143,145],'5II':[145,146,147,151],'6':[151,155,160,164],'7':[164,169,175,182]}
CALC=set(range(577,596))|set(range(735,772))
FIXLVL={**{f'3.{n}':'А' for n in range(67,81)},**{f'3.{n}':'Б' for n in range(141,146)},**{f'4.{n}':'А' for n in range(144,151)},**{f'4.{n}':'Б' for n in range(277,291)},**{f'5I.{n}':'А' for n in range(98,102)},**{f'5II.{n}':'А' for n in range(271,275)},**{f'5II.{n}':'Б' for n in range(291,305)},'2.704':'Б','2.705':'Б','2.706':'Б','2.358':'А','2.359':'А','2.360':'А','2.361':'А','2.362':'А'}
NOTE=' (изчислено от Claude – в копието на помагалото този отговор не се чете)'
import os
def IMG(k):
    r=[f'fig/{k}.jpg']+[f'fig/{k}-{i}.jpg' for i in range(2,6)]
    return [x for x in r if os.path.exists(x)]
def lvl(key,pg):
    if key in FIXLVL: return FIXLVL[key]
    top=key.split('.')[0];r=LVR.get(top)
    if not r or not pg: return ''
    return 'А' if pg<r[1] else 'Б' if pg<r[2] else 'В'
for name in sys.argv[1:]:
    d=json.load(open(name+'.json',encoding='utf-8'))
    tasks=[{'key':t['key'],'page':t['page'],'lvl':lvl(t['key'],t['page']),'text':t['text'],'options':t.get('options',[]),**({'img':IMG(t['key'])} if IMG(t['key']) else {})} for t in d]
    answers=[{'key':t['key'],'answer':t['_ans']+(NOTE if t['key'].startswith('2.') and int(t['key'].split('.')[1]) in CALC else '')} for t in d if t.get('_ans')]
    doc={'type':'book','kind':'mixed','file':'Архимед '+name,'tasks':tasks,'answers':answers,'at':'2026-12-05T22:00:00Z','src':'claude'}
    json.dump(doc,open(name+'.doc.json','w',encoding='utf-8'),ensure_ascii=False)
    print(name,len(tasks),len(answers),len(json.dumps(doc,ensure_ascii=False)))
