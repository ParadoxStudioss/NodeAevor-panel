"""Design-contract validation; not a runtime extension loader."""
import json
from pathlib import Path
from jsonschema import Draft202012Validator, FormatChecker, ValidationError
from copy import deepcopy

root = Path(__file__).resolve().parents[2] / 'docs/nodeaevor/contracts'
load = lambda name: json.loads((root / name).read_text())
module_validator = Draft202012Validator(load('module-v1.schema.json'))
event_validator = Draft202012Validator(load('event-v1.schema.json'), format_checker=FormatChecker())

def validate_modules(modules):
    graph = {}
    for module in modules:
        module_validator.validate(module)
        mid = module['id']
        if mid in graph: raise ValueError('duplicate module id')
        graph[mid] = module['dependencies']
    done = set()
    visiting = set()
    def visit(mid):
        if mid not in graph: raise ValueError('missing dependency')
        if mid in visiting: raise ValueError('cyclic dependency')
        if mid in done: return
        visiting.add(mid)
        for dep in graph[mid]: visit(dep)
        visiting.remove(mid); done.add(mid)
    for mid in graph: visit(mid)

def must_reject(fn, value):
    try: fn(value)
    except (ValidationError, ValueError): return
    raise AssertionError('unsafe contract was accepted')

modules = load('modules.example.json')
validate_modules(modules)
for change in ('enabled', 'duplicate', 'missing', 'cycle', 'arbitrary-code'):
    data = deepcopy(modules)
    if change == 'enabled': data[0]['default_enabled'] = True
    if change == 'duplicate': data.append(data[0])
    if change == 'missing': data[0]['dependencies'] = ['nodeaevor.missing']
    if change == 'cycle': data[0]['dependencies'] = ['nodeaevor.incidents']
    if change == 'arbitrary-code': data[0]['script'] = 'unreviewed'
    must_reject(validate_modules, data)
event = {'schema':1,'event_id':'00000000-0000-4000-8000-000000000001','revision':1,'kind':'node.outage','occurred_at':'2026-01-01T00:00:00Z','subject':{'type':'node','id':'fixture'},'operation_id':'00000000-0000-4000-8000-000000000002','severity':'critical'}
event_validator.validate(event)
for patch in ({'revision':0},{'event_id':'invalid'},{'occurred_at':'2026-01-01T00:00:00+01:00'},{'webhook_url':'secret'}):
    must_reject(event_validator.validate, {**event, **patch})
print('11 module/event schema and rejection checks passed')
