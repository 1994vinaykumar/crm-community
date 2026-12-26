"""Test the shipped HTTP handlers with temporary sessions, no cloud connections."""
from browser import serve, KEY, PASSWORD
from urllib.request import Request, build_opener, HTTPCookieProcessor, ProxyHandler
from urllib.parse import urlencode
from urllib.error import HTTPError
import re, json, hmac, secrets

SIGNING=secrets.token_hex(20)
VERIFY=secrets.token_hex(20)

def run(base, demo):
    client=build_opener(ProxyHandler({}),HTTPCookieProcessor())
    def get(path=''):
        return client.open(base+path).read().decode()
    def post(path,action,**args):
        html=get(path)
        token=re.search(r'name="csrf" value="(\w+)"',html)[1]
        data=urlencode(dict(csrf=token,action=action,**args)).encode()
        return client.open(base+path,data).read().decode()
    if demo:
        assert 'Harbor Studio' in get()
        assert 'Simulated output' in post('?p=inbox&id=1','send',id=1,body='Simulated output')
        assert 'Private note' in post('?p=inbox&id=1','note',id=1,note='Private note')
        for route in ['home','inbox','leads','reports','followups','automation','team','settings','new','profile']:
            assert '<h1>' in get('?p='+route)
        print('Demo views, simulated reply and note passed')
        return
    assert 'Create your workspace' in get()
    opts=dict(name='Sam',email='admin@example.test',password=PASSWORD,brand_name='Studio',timezone='UTC',color='#104634')
    assert 'Check the setup' in post('','setup',setup_key='invalid',**opts)
    assert 'Welcome, Sam' in post('','setup',setup_key=KEY,**opts)
    assert 'WhatsApp line added' in post('?p=settings','line',remote_id='100',label='Line A',phone='+12025550101')
    verify=urlencode({'hub.mode':'subscribe','hub.verify_token':VERIFY,'hub.challenge':'test'})
    assert get('webhook.php?'+verify)=='test'
    value={'metadata':{'phone_number_id':'100'},'messages':[{'from':'12025550145','type':'text','id':'example','text':{'body':'Hello from the test'}}]}
    raw=json.dumps({'entry':[{'changes':[{'value':value}]}]}).encode()
    signed='sha256='+hmac.digest(SIGNING.encode(),raw,'sha256').hex()
    request=Request(base+'webhook.php',raw,{'X-Hub-Signature-256':signed,'Content-Type':'application/json'})
    assert client.open(request).read()==b'OK'
    assert client.open(request).read()==b'OK'
    assert 'Hello from the test' in get('?p=inbox')
    assert 'Agent added' in post('?p=team','member',name='Taylor',email='agent@example.test',password=PASSWORD)
    assert 'Assignment rule added' in post('?p=automation','route',field='source',value='manual',assigned_to=1)
    assert 'Automation enabled' in post('?p=automation','auto',event='created',action_type='tag',value='fresh')
    for source,name,phone in [('manual','Restricted','+12025550100'),('referral','Assigned','+12025550101')]:
        assert 'value="fresh"' in post('?p=new','create',source=source,name=name,phone=phone,pipeline_id=1,score='hot')
    assert 'Lead updated' in post('?p=inbox&id=2','save',id=2,name='Restricted',assigned_to=1,pipeline_id=1,stage='won',score='hot',followup_at='2027-02-02T14:30')
    assert 'Restricted' in get('?p=followups')
    assert 'Follow-up completed' in post('?p=followups','done',id=2)
    assert 'Restricted' in post('?p=leads','export')
    assert 'Welcome back' in post('','logout')
    assert 'Welcome, Taylor' in post('','login',email='agent@example.test',password=PASSWORD)
    assert 'Assigned' in get('?p=leads') and 'Restricted' not in get('?p=leads')
    assert 'Restricted' not in get('?p=inbox&id=2')
    assert 'Admins only' in post('','export')
    try:
        client.open(base,b'action=logout')
        raise AssertionError('Missing CSRF check')
    except HTTPError as e:
        assert e.code==403
    print('Setup lock, install, authentication, routing, workflow, edit, follow-ups, export and role isolation passed')

for mode in (False, True):
    with serve(mode, WA_APP_SECRET=SIGNING, WA_VERIFY_TOKEN=VERIFY) as base:
        run(base,mode)
