#!/usr/bin/env python3
"""Run on an independently hosted machine with a private state directory and separate credentials.
One invocation per timer tick. Does not require Panel DB, queue, or app secrets.
"""
import argparse
import fcntl
import json
import os
import re
import stat
import tempfile
import time
import urllib.error
import urllib.parse
import urllib.request

class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, *args, **kwargs):
        return None

OPENER = urllib.request.build_opener(urllib.request.ProxyHandler({}), NoRedirect())

def valid_url(url, discord=False):
    p = urllib.parse.urlsplit(url)
    if p.scheme != 'https' or not p.hostname or p.username or p.password or p.port or p.query or p.fragment:
        raise ValueError('Invalid HTTPS endpoint')
    if discord:
        if p.hostname != 'discord.com' or not re.fullmatch(r'/api/webhooks/[0-9]{15,22}/[A-Za-z0-9_-]{20,200}', p.path):
            raise ValueError('Invalid independent Discord endpoint')
    elif p.path != '/api/nodeaevor/v1/heartbeat':
        raise ValueError('Invalid heartbeat path')
    return url

def probe(url, token, now, opener=OPENER):
    try:
        req = urllib.request.Request(url, headers={'Authorization': 'Bearer '+token, 'Accept': 'application/json'})
        with opener.open(req, timeout=8) as r:
            raw = r.read(4097)
            if r.status != 200 or len(raw)>4096: return False
            doc = json.loads(raw)
            at = doc.get('observed_at')
            return doc.get('status')=='healthy' and type(at) is int and abs(now-at)<=120
    except (OSError, ValueError, TypeError, AttributeError):
        return False

def advance(state, healthy, now, confirm=120, max_gap=150):
    s = {'last': 0, 'candidate': None, 'since': None, 'active': False, 'pending': None, **state}
    if now <= s['last']: return s, None
    if now-s['last']>max_gap or s['candidate'] is not healthy:
        s['candidate'],s['since']=healthy,now
    s['last']=now
    event=None
    if now-s['since']>=confirm and s['active']==healthy:
        s['active']=not healthy
        event='recovery' if healthy else 'open'
        s['pending']={'event':event,'state':'queued','at':now,'due':now,'attempts':0}
    return s,event

def write_state(path, state):
    directory=os.path.dirname(path)
    fd,tmp=tempfile.mkstemp(prefix='.watchdog-',dir=directory)
    try:
        with os.fdopen(fd,'w') as f:
            json.dump(state,f,sort_keys=True);f.flush();os.fsync(f.fileno())
        os.replace(tmp,path)
        d=os.open(directory,os.O_RDONLY|os.O_DIRECTORY)
        try: os.fsync(d)
        finally: os.close(d)
    finally:
        if os.path.exists(tmp): os.unlink(tmp)

def read_state(path):
    try:
        fd=os.open(path,os.O_RDONLY|os.O_NOFOLLOW)
    except FileNotFoundError: return {}
    with os.fdopen(fd,'r') as f:
        info=os.fstat(f.fileno())
        if not stat.S_ISREG(info.st_mode) or info.st_mode&0o077 or info.st_size>16384:
            raise ValueError('Unsafe watchdog state')
        doc=json.load(f)
        if not isinstance(doc,dict): raise ValueError('Invalid watchdog state')
        return doc

def send_result(url,event,opener=OPENER):
    text='Independent monitor: Panel heartbeat unavailable or degraded. Node or game-server downtime is not established.' if event=='open' else 'Independent monitor: sustained healthy Panel heartbeat observed.'
    payload=json.dumps({'content':text,'allowed_mentions':{'parse':[]}}).encode()
    req=urllib.request.Request(url+'?wait=true',data=payload,headers={'Content-Type':'application/json'},method='POST')
    try:
        with opener.open(req,timeout=10) as r:
            return ('sent' if 200<=r.status<300 else 'uncertain'),0
    except urllib.error.HTTPError as e:
        if e.code==429:
            try: delay=max(1,min(3600,int(float(e.headers.get('Retry-After','60')))))
            except (ValueError,TypeError,OverflowError,AttributeError): delay=60
            return 'retryable',delay
        return ('failed' if 400<=e.code<500 else 'uncertain'),0
    except OSError:
        return 'uncertain',0

def send(url,event,opener=OPENER):
    return send_result(url,event,opener)[0]

def main():
    p=argparse.ArgumentParser(description=__doc__);p.add_argument('--state-dir',required=True);a=p.parse_args()
    token=os.environ.get('NODEAEVOR_WATCHDOG_TOKEN','')
    if not 32<=len(token)<=256: raise ValueError('Independent token is required')
    endpoint=valid_url(os.environ['NODEAEVOR_WATCHDOG_HEARTBEAT']);discord=valid_url(os.environ['NODEAEVOR_WATCHDOG_DISCORD'],True)
    os.makedirs(a.state_dir,mode=0o700,exist_ok=True);info=os.lstat(a.state_dir)
    if not stat.S_ISDIR(info.st_mode) or info.st_mode&0o077: raise ValueError('State directory must be private')
    lock=os.open(os.path.join(a.state_dir,'lock'),os.O_CREAT|os.O_RDWR|os.O_NOFOLLOW,0o600)
    try:
        fcntl.flock(lock,fcntl.LOCK_EX|fcntl.LOCK_NB)
        path=os.path.join(a.state_dir,'state.json');state=read_state(path)
        # A terminated process may have sent the reserved message. Never replay it automatically.
        if (state.get('pending') or {}).get('state')=='reserved':
            state['pending']['state']='uncertain';write_state(path,state)
        now=int(time.time());state,event=advance(state,probe(endpoint,token,now),now)
        write_state(path,state)
        pending=state.get('pending') or {}
        if pending.get('state')=='queued' and pending.get('due',0)<=now:
            pending['state']='reserved';pending['attempts']=pending.get('attempts',0)+1
            write_state(path,state) # crash after this point is an uncertain delivery, not a replay
            outcome,delay=send_result(discord,pending['event'])
            if outcome=='retryable' and pending['attempts']<5:
                pending['state']='queued';pending['due']=int(time.time())+delay
            else: pending['state']='failed' if outcome=='retryable' else outcome
            write_state(path,state)
            print('watchdog transition:',pending['event'],pending['state'])
        else: print('watchdog state:', 'incident active' if state['active'] else 'no confirmed incident')
    except BlockingIOError:
        print('watchdog: another invocation owns the state')
    finally: os.close(lock)
if __name__=='__main__':
    try: main()
    except Exception:
        # Never print an exception containing a secret URL, bearer or response body.
        raise SystemExit('watchdog failed; check private configuration and state')
