import json, pathlib, copy
from jsonschema import Draft202012Validator, ValidationError
root=pathlib.Path(__file__).resolve().parents[2]
schema=json.loads((root/'docs/nodeaevor/contracts/minecraft-plan-v1.schema.json').read_text());Draft202012Validator.check_schema(schema);v=Draft202012Validator(schema)
a={'schema':1,'action':'version','server':1,'actor':2,'revision':'a'*64,'expires':1800000600,'current':{'family':'vanilla','game':'1.21.1','loader':None,'build':None,'image':'fixture/java:21'},'target':{'family':'vanilla','game':'1.21.1','kind':'server','egg_id':3,'egg_digest':'b'*64,'launch_contract':'reviewed egg startup'},'runtime':{'major':21,'image':'fixture/java:21'},'paths':['reviewed server JAR'],'content':[],'source_digests':[{'url':'https://piston-meta.mojang.com/mc/game/version_manifest_v2.json','sha256':'c'*64}],'requires':['stopped','verified_backup','maintenance','permission_recheck','exact_artifact_verification','reviewed_eula','verified_installed_inventory'],'preserve':['worlds'],'plan_digest':'d'*64}
v.validate(a);n=1
for mutate in [lambda x:x.update(command='arbitrary'),lambda x:x['target'].update(args=['arbitrary']),lambda x:x['runtime'].update(entrypoint='arbitrary'),lambda x:x['requires'].remove('verified_backup'),lambda x:x.update(revision='bad'),lambda x:x['source_digests'][0].update(url='http://bad'),lambda x:x['target'].update(family='unreviewed'),lambda x:x['content'].append({'script':'arbitrary'})]:
 b=copy.deepcopy(a);mutate(b)
 try:v.validate(b)
 except ValidationError:n+=1
 else:raise AssertionError(b)
print(f'{n} handoff schema checks passed')

# Validate the actual PHP-generated nested manifest handoff, not only a synthetic JSON shape.
import os, subprocess, tempfile
with tempfile.TemporaryDirectory() as tmp:
    out=pathlib.Path(tmp)/'pack-contract.json'
    subprocess.run(['php',str(root/'tools/nodeaevor/test_stage16_modpacks.php')],check=True,capture_output=True,env={**os.environ,'NODEAEVOR_TEST_CONTRACT_OUTPUT':str(out)})
    pack=json.loads(out.read_text());v.validate(pack)
    n=1
    batch={'url':'https://api.curseforge.com/v1/mods/files','sha256':'a'*64,'request':{'fileIds':[101,201]}}
    pack['source_digests'].append(batch);v.validate(pack);n+=1
    for mutate in [lambda x:x['target'].pop('pack_manifest'),lambda x:x['target']['pack_manifest']['files'][0].update(command='arbitrary'),lambda x:x['target']['pack_manifest']['files'][0]['checksum'].update(value='bad'),lambda x:x['target']['pack_manifest']['archives'][0].update(depth=4),lambda x:x['source_digests'][-1].update(url='https://evil.example/x'),lambda x:x['source_digests'][-1].update(request={'modIds':[101]}),lambda x:x['source_digests'][-1].update(request={'fileIds':[101,101]})]:
        b=copy.deepcopy(pack);mutate(b)
        try:v.validate(b)
        except ValidationError:n+=1
        else:raise AssertionError(b)
    print(f'{n} nested manifest handoff schema checks passed')
properties=copy.deepcopy(a);properties['action']='properties-update';properties['target']['kind']='content';properties['target']['expected_file_checksum']={'algorithm':'sha256','value':'a'*64};properties['target']['properties_edits']={'difficulty':'hard'};properties['paths']=['server.properties'];v.validate(properties)
world=copy.deepcopy(a);world['action']='world-export';world['target']['kind']='content';world['target']['world']='world';world['paths']=['world'];v.validate(world)
n=2
for x in [copy.deepcopy(properties),copy.deepcopy(world)]:
 if x['action']=='properties-update':x['target']['properties_edits']['rcon.password']='secret'
 else:x['target']['world']='../bad'
 try:v.validate(x)
 except ValidationError:n+=1
 else:raise AssertionError(x)
print(f'{n} management handoff schema checks passed')
