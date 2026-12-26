"""End-to-end tests. Only an isolated copy runs, with no inherited provider settings."""
from contextlib import contextmanager
from pathlib import Path

import os, secrets, shutil, socket, subprocess, tempfile, time

ROOT = Path(__file__).resolve().parents[1]
KEY, PASSWORD = secrets.token_hex(20), secrets.token_urlsafe(20)

@contextmanager
def serve(demo, **settings):
    with tempfile.TemporaryDirectory() as temp:
        for name in ('app','public'):
            shutil.copytree(ROOT / name, Path(temp) / name)
        with socket.socket() as sock:
            sock.bind(('127.0.0.1',0))
            port=sock.getsockname()[1]
        addr=f'127.0.0.1:{port}'
        env=dict(PATH=os.environ['PATH'],CRM_SETUP_KEY=KEY,CRM_DEMO=str(int(demo)),**settings)
        with tempfile.TemporaryFile() as log:
            proc=subprocess.Popen(['php','-d','disable_functions=curl_exec,mail','-d',f'session.save_path={temp}',
                                   '-S',addr,'-t','public'],cwd=temp,env=env,stdout=log,stderr=log)
            try:
                for _ in range(80):
                    try:
                        with socket.create_connection(('127.0.0.1',port),.25): break
                    except OSError: time.sleep(.05)
                yield f'http://{addr}/'
            finally:
                proc.terminate()
                proc.wait()
                log.seek(0)
                errors=[s for s in log.read().decode().splitlines() if any(x in s for x in ['Fatal error','Warning:', 'CRM Error','[500]','Deprecated:','Uncaught'])]
                if errors: print(f'{len(errors)} server errors or warnings')
                assert not errors

def width_ok(p):
    p.evaluate('document.fonts.ready')
    assert p.evaluate('document.documentElement.scrollWidth <= innerWidth'), p.url
    assert 'could not complete' not in p.inner_text('body'),p.url

def fill(p,name,value):
    p.locator(f'[name="{name}"]').first.fill(value)

def click(p,text):
    p.get_by_role('button',name=text,exact=True).first.click()

def login(p,mail):
    fill(p,'email',mail)
    fill(p,'password',PASSWORD)
    click(p,'Sign in')

def verify(browser):
    with serve(False) as base:
        p=browser.new_page()
        p.set_default_timeout(4000)
        p.goto(base)
        assert 'Create your workspace' in p.inner_text('body')
        fill(p,'setup_key',KEY)
        fill(p,'name','Test Admin')
        fill(p,'email','admin@example.test')
        fill(p,'password',PASSWORD)
        fill(p,'brand_name','Blue Studio')
        click(p,'Create workspace')
        assert 'Welcome, Test' in p.inner_text('body')
        p.goto(base+'?p=team')
        fill(p,'name','Agent One')
        fill(p,'email','agent@example.test')
        fill(p,'password',PASSWORD)
        click(p,'Create agent')
        assert 'Agent added' in p.inner_text('body')
        p.goto(base+'?p=automation')
        fill(p,'value','manual')
        p.select_option('select[name=assigned_to]',label='Test Admin')
        click(p,'Add assignment rule')
        p.locator('input[name=value]').last.fill('fresh')
        click(p,'Enable workflow')
        for source,name,phone in [('manual','Restricted','+12025550101'),('referral','Assigned','+12025550102')]:
            p.goto(base+'?p=new')
            fill(p,'name',name)
            fill(p,'phone',phone)
            p.select_option('select[name=source]',source)
            click(p,'Create lead')
            assert p.input_value('input[name=tags]')=='fresh'
            p.select_option('select[name=stage]','qualified')
            fill(p,'followup_at','2027-02-02T14:30')
            click(p,'Save changes')
            assert 'Lead updated' in p.inner_text('body')
        p.goto(base+'?p=followups')
        click(p,'Done')
        p.goto(base+'?p=leads')
        p.set_input_files('input[name=csv]',dict(name='sample.csv',mimeType='text/csv',
            buffer=b'name,phone,created_at\nRiver,+12025550177,2025-03-02 08:00:00\nRiver,+12025550177,2025-03-02 08:00:00\n'))
        click(p,'Import leads')
        assert 'Imported 1 leads. Skipped 1' in p.inner_text('body')
        with p.expect_download() as export:
            click(p,'Export all')
        assert '2025-03-02 08:00:00' in export.value.path().read_text()
        click(p,'Sign out')
        login(p,'agent@example.test')
        p.goto(base+'?p=leads')
        assert 'Assigned' in p.inner_text('body') and 'Restricted' not in p.inner_text('body')
        p.goto(base+'?p=inbox&id=1')
        assert 'Restricted' not in p.content() and 'unavailable' in p.inner_text('body')
        r=p.request.post(base,form={'action':'logout'})
        assert r.status==403
        p.close()
        print('Fresh setup, login, team, routing, workflow, follow-up, CSV, permissions and CSRF passed.')
    with serve(True) as base:
        p=browser.new_page()
        p.set_default_timeout(4000)
        for width in [1360,1024,768,390,320]:
            p.set_viewport_size({'width':width,'height':880})
            for route in ['home','inbox','inbox&id=1','leads','followups','reports','automation','team','settings','new','profile']:
                p.goto(base+'?p='+route)
                width_ok(p)
                if os.getenv('SHOTS') and width==1360 and route in ('home','inbox'):
                    p.screenshot(path=str(ROOT/'docs'/(route+'.png')))
        p.goto(base+'?p=inbox&id=1')
        fill(p,'body','Simulated answer')
        click(p,'Send reply')
        assert 'Simulated answer' in p.inner_text('body')
        fill(p,'note','Internal only')
        click(p,'Add note')
        assert 'Internal only' in p.inner_text('body')
        p.close()
        print('Demo, reply, private note and 55 viewport checks passed.')

if __name__=='__main__':
    from playwright.sync_api import sync_playwright
    with sync_playwright() as pw:
        browser=pw.chromium.launch()
        try: verify(browser)
        finally: browser.close()
