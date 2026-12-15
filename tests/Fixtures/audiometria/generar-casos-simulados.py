# Genera casos-simulados.json (python tests/Fixtures/audiometria/generar-casos-simulados.py, desde la raíz). Los resultados esperados se calculan aquí,
# en Python y aparte del código PHP, para que la prueba compare dos implementaciones de las mismas reglas (las simuladas de config/clinico.php).
import json
F=[250,500,1000,2000,3000,4000,6000,8000]
P=dict(nr=125,pta=[500,1000,2000,3000],sal=[500,1000,2000],eli=4000,lim=25,cen=4000,vec=[3000,6000],conv=[500,1000,2000],zona=[500,1000,2000,3000],func=40,cambio=15,comp=[500,1000,2000,3000,4000,6000],
 gs=[('A',16),('B',30),('C',45),('D',60),('E',90),('F',None)], ge=[('A',7),('B',14),('C',22),('D',29),('E',None)],
 pres={'H':[(0,0),(30,3),(35,7),(40,11),(45,15),(50,20),(55,26),(60,32)],'M':[(0,0),(30,2),(35,4),(40,7),(45,10),(50,14),(55,19),(60,24)]})
def v(o,f): x=o.get(str(f)); return P['nr'] if x=='NR' else x
def prom(l): return round(sum(l)/len(l)+1e-9,1)
def grado(x,g):
    for k,h in g:
        if h is None or x<=h: return k
def oido(o,edad,sexo):
    ok=lambda fs: all(v(o,f) is not None for f in fs)
    r={}
    r['pta']=prom([v(o,f) for f in P['pta']]) if ok(P['pta']) else None
    r['sal']=grado(prom([v(o,f) for f in P['sal']]),P['gs']) if ok(P['sal']) else None
    if v(o,4000) is not None and edad is not None and sexo in P['pres']:
        c=[c for d,c in P['pres'][sexo] if edad>=d][-1]; r['eli']=grado(v(o,4000)-c,P['ge'])
    else: r['eli']=None
    if ok(P['vec']+P['conv']+[4000]):
        pasa=lambda f:v(o,f)>P['lim']
        r['larsen']='Grado III' if any(map(pasa,P['conv'])) else 'Grado II' if pasa(4000) and any(map(pasa,P['vec'])) else 'Grado I' if pasa(4000) else 'Normal'
    else: r['larsen']=None
    if ok(F):
        altas=[f for f in F if v(o,f)>P['lim']]
        r['clasificacion']='normal' if not altas else 'normal_zona_lenguaje_con_descensos' if not set(altas)&set(P['zona']) else 'funcional_zona_lenguaje_con_descensos' if prom([v(o,f) for f in P['zona']])<=P['func'] else 'hipoacusia'
    else: r['clasificacion']=None
    return r
def caso(nombre,edad,sexo,d,i,base=None,conf=False):
    act={'derecho':dict(zip(map(str,F),d)),'izquierdo':dict(zip(map(str,F),i))}
    for o in act.values():
        for k in [k for k,x in o.items() if x is None]: del o[k]
    b=None if base is None else {'derecho':dict(zip(map(str,F),base[0])),'izquierdo':dict(zip(map(str,F),base[1]))}
    e={'derecho':oido(act['derecho'],edad,sexo),'izquierdo':oido(act['izquierdo'],edad,sexo)}
    cs=[c['clasificacion'] for c in e.values()]
    e['interpretacion']=None if None in cs else ['normal_bilateral','descenso_unilateral','descenso_bilateral'][sum(c!='normal' for c in cs)]
    if b is None: e['comparacion']='no_se_compara'; e['proponer_como_base']=True
    else:
        cambio=any(v(act[o],f) is not None and v(b[o],f) is not None and v(act[o],f)-v(b[o],f)>=P['cambio'] for o in act for f in P['comp'])
        e['comparacion']=('cuap' if conf else 'cuat') if cambio else 'sin_cambios'; e['proponer_como_base']=cambio and conf
    return {'caso':nombre,'edad':edad,'sexo':sexo,'es_confirmacion':conf,'actual':act,'base':b,'esperado':e}
N=[10,10,10,15,15,20,20,20]
casos=[
 caso('01 Audición normal, primera audiometría',28,'M',[5,10,10,10,15,15,10,10],[10,10,5,10,10,15,15,10]),
 caso('02 Muesca en 4000 Hz en un oído (descenso unilateral)',35,'H',[10,10,10,15,20,35,25,20],[10,10,10,15,20,20,20,15],base=(N,N)),
 caso('03 Descenso bilateral en agudos, zona de lenguaje normal',42,'H',[10,15,15,20,25,45,40,30],[15,15,15,20,25,50,45,35],base=([10,15,15,20,25,40,35,30],[15,15,15,20,25,45,40,35])),
 caso('04 Funcional en zona de lenguaje',51,'H',[15,20,20,30,40,55,50,45],[15,20,25,30,35,50,45,40]),
 caso('05 Hipoacusia bilateral',58,'M',[30,40,45,50,55,60,65,60],[35,40,45,55,60,65,70,65]),
 caso('06 CUAT: cambio de 20 dB en 4000 Hz frente a la base',33,'H',[10,10,15,15,20,30,25,20],[10,10,15,15,25,40,30,20],base=([10,10,10,15,15,20,20,20],[10,10,10,10,15,20,20,15])),
 caso('07 CUAP: la confirmación mantiene el cambio',33,'H',[10,10,15,15,20,30,25,20],[10,10,15,15,25,40,30,20],base=([10,10,10,15,15,20,20,20],[10,10,10,10,15,20,20,15]),conf=True),
 caso('08 Mejora frente a la base: no es un cambio',40,'M',[10,10,10,10,15,15,15,10],[10,10,10,10,15,20,15,10],base=([15,20,20,25,30,35,30,25],[15,20,20,25,30,35,30,25])),
 caso('09 Sin respuesta en 8000 Hz del oído izquierdo',47,'M',[20,20,25,25,30,40,45,50],[20,25,25,30,35,45,60,'NR']),
 caso('10 Falta una frecuencia: no se clasifica ese oído',30,'H',[10,10,10,10,None,15,15,10],[10,10,10,10,10,15,15,10]),
]
open('tests/Fixtures/audiometria/casos-simulados.json','w',encoding='utf-8',newline='\n').write(json.dumps({'simulados':True,'nota':'Casos inventados para probar el motor mientras llegan los 10 casos reales anonimizados de la profesional. Reemplácelos por casos-reales.json; no son referencia clínica.','casos':casos},ensure_ascii=False,indent=2)+'\n')
for c in casos: print(c['caso'],'|',c['esperado']['derecho']['clasificacion'],c['esperado']['izquierdo']['clasificacion'],c['esperado']['interpretacion'],c['esperado']['comparacion'],c['esperado']['derecho']['eli'],c['esperado']['izquierdo']['larsen'])
