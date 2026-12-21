import json, tempfile, pathlib, unittest, os, urllib.error, ssl, threading, subprocess, http.server
import incident_watchdog as w

class WatchdogTests(unittest.TestCase):
    def test_confirm_recover_and_restart(self):
        s={};events=[]
        for at,ok in [(1000,False),(1060,False),(1120,False),(1180,False),(1240,True),(1300,True),(1360,True)]:
            s,e=w.advance(json.loads(json.dumps(s)),ok,at)
            if e: events.append(e)
        self.assertEqual(events,['open','recovery']);self.assertFalse(s['active'])
    def test_gap_not_confirmation(self):
        s,e=w.advance({},False,1000);self.assertIsNone(e)
        s,e=w.advance(s,False,2000);self.assertIsNone(e);self.assertFalse(s['active'])
    def test_duplicate_tick(self):
        s,_=w.advance({},False,1000);r,e=w.advance(s,True,1000);self.assertIsNone(e);self.assertEqual(r,s)
    def test_private_atomic_state(self):
        with tempfile.TemporaryDirectory() as d:
            path=os.path.join(d,'state.json');self.assertEqual(w.read_state(path),{})
            w.write_state(path,{'active':True,'pending':{'state':'reserved'}});self.assertEqual(w.read_state(path)['pending']['state'],'reserved')
            self.assertEqual(os.stat(path).st_mode&0o777,0o600);os.chmod(path,0o644)
            with self.assertRaises(ValueError):w.read_state(path)
            os.unlink(path);os.symlink('/etc/passwd',path)
            with self.assertRaises(OSError):w.read_state(path)
    def test_url_boundaries(self):
        self.assertEqual(w.valid_url('https://panel.example.com/api/nodeaevor/v1/heartbeat'),'https://panel.example.com/api/nodeaevor/v1/heartbeat')
        for bad in ['http://panel.example.com/api/nodeaevor/v1/heartbeat','https://panel.example.com/else','https://panel.example.com/api/nodeaevor/v1/heartbeat?secret=x','https://user:pass@panel.example.com/api/nodeaevor/v1/heartbeat']:
            with self.subTest(bad=bad):
                with self.assertRaises(ValueError):w.valid_url(bad)
        with self.assertRaises(ValueError):w.valid_url('https://discord.com.evil.example/api/webhooks/123456789012345678/'+'a'*40,True)
    def test_probe_and_send_fake_transport(self):
        class Response:
            status=200
            def __init__(self,body):self.body=body
            def read(self,n):return self.body[:n]
            def __enter__(self):return self
            def __exit__(self,*args):pass
        class Opener:
            def __init__(self,doc):self.doc=doc;self.request=None
            def open(self,req,timeout):self.request=req;return Response(json.dumps(self.doc).encode())
        url='https://panel.example.com/api/nodeaevor/v1/heartbeat';o=Opener({'status':'healthy','observed_at':1000})
        self.assertTrue(w.probe(url,'x'*32,1000,o));self.assertEqual(o.request.get_header('Authorization'),'Bearer '+'x'*32)
        self.assertFalse(w.probe(url,'x'*32,1201,o));self.assertFalse(w.probe(url,'x'*32,1000,Opener({'status':'degraded','observed_at':1000})))
        self.assertEqual(w.send('https://discord.com/api/webhooks/123456789012345678/'+'a'*40,'open',o),'sent');self.assertEqual(json.loads(o.request.data)['allowed_mentions'],{'parse':[]});self.assertNotIn('Authorization',o.request.headers)
        class Failing:
            def open(self,*args,**kwargs):raise OSError('simulated unavailable')
        self.assertFalse(w.probe(url,'x'*32,1000,Failing()));self.assertEqual(w.send('https://discord.com/api/webhooks/123456789012345678/'+'a'*40,'open',Failing()),'uncertain')
    def test_rate_limit_retry_is_definitive(self):
        class RateLimited:
            def open(self,req,timeout): raise urllib.error.HTTPError(req.full_url,429,'rate limited',{'Retry-After':'91'},None)
        self.assertEqual(w.send_result('https://discord.com/api/webhooks/123456789012345678/'+'a'*40,'open',RateLimited()),('retryable',91))
    def test_disconnected_local_tls_fixture(self):
        # A local synthetic HTTPS process, not a real Panel or provider.
        with tempfile.TemporaryDirectory() as d:
            cert=os.path.join(d,'cert.pem');key=os.path.join(d,'key.pem')
            subprocess.run(['openssl','req','-x509','-newkey','rsa:2048','-nodes','-days','1','-subj','/CN=localhost','-addext','subjectAltName=DNS:localhost','-keyout',key,'-out',cert],check=True,stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL)
            class Handler(http.server.BaseHTTPRequestHandler):
                def do_GET(self):
                    body=json.dumps({'status':'healthy','observed_at':1000}).encode();self.send_response(200);self.send_header('Content-Length',str(len(body)));self.end_headers();self.wfile.write(body)
                def log_message(self,*args):pass
            server=http.server.HTTPServer(('127.0.0.1',0),Handler)
            context=ssl.SSLContext(ssl.PROTOCOL_TLS_SERVER);context.load_cert_chain(cert,key);server.socket=context.wrap_socket(server.socket,server_side=True)
            thread=threading.Thread(target=server.serve_forever,daemon=True);thread.start()
            client=urllib.request.build_opener(urllib.request.ProxyHandler({}),w.NoRedirect(),urllib.request.HTTPSHandler(context=ssl.create_default_context(cafile=cert)))
            url='https://localhost:'+str(server.server_port)+'/api/nodeaevor/v1/heartbeat'
            try:self.assertTrue(w.probe(url,'x'*32,1000,client))
            finally:server.shutdown();server.server_close();thread.join()
            self.assertFalse(w.probe(url,'x'*32,1000,client))
if __name__=='__main__':unittest.main(verbosity=2)
