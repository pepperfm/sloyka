"""Profile A independent acceptance. Default: clean sources, frozen installs, fresh audits."""
from pathlib import Path
import argparse
import hashlib
import json
import os
import runpy
import shutil
import subprocess
import sys
import tempfile
import time

S = runpy.run_path(str(Path(__file__).with_name("profile-a-support.py")))
ROOT, PROFILE, M1 = S["ROOT"], S["PROFILE"], S["M1"]
check, run = S["check"], S["run"]
sys.path.insert(0,str(ROOT/"research/spikes/m4"))
from cluster import disposable
C = runpy.run_path(str(PROFILE/"acceptance/contracts.py"))
INTEGRITY = runpy.run_path(str(Path(__file__).with_name("profile-a-integrity.py")))
VARIANTS = ("framework","laravel","nuxt")
SCHEMA = (PROFILE/"schema.sql").read_text()
FIXTURES = (PROFILE/"fixtures.sql").read_text()

def endpoint(cluster, variant, role, env):
    native = cluster.probe_env(variant, variant+"_"+role)
    local = dict(env)
    host,port,name,user,pwd,marker=(native["M4_DB_"+key] for key in ("HOST","PORT","NAME","USER","PASSWORD","MARKER"))
    if variant=="framework":
        local.update(TASKS_DB_SOCKET=host,TASKS_DB_PORT=port,TASKS_DB_NAME=name,TASKS_DB_USER=user,TASKS_DB_PASSWORD=pwd,TASKS_DB_MARKER=marker)
    elif variant=="laravel":
        local.update(DB_HOST=host,DB_PORT=port,DB_DATABASE=name,DB_USERNAME=user,DB_PASSWORD=pwd,PROFILE_DB_MARKER=marker)
    else:
        local.update(PROFILE_DB_HOST=host,PROFILE_DB_PORT=port,PROFILE_DB_NAME=name,PROFILE_DB_USER=user,PROFILE_DB_PASSWORD=pwd,PROFILE_DB_MARKER=marker)
    return local

def probe(variant, app, env, action="identity"):
    if variant=="framework":
        if action=="rollback":
            return run(app,["php",str(ROOT/"tests/Integration/Tasks/probe.php"),str(app)],env)
        S["M2"]["verify_tasks_target"](app,env,ROOT/"tests/Fixtures/Database/owned-tasks.php")
        return
    command=["php","tests/profile-probe.php",action] if variant=="laravel" else ["node","tests/profile-probe.mjs",action]
    run(app,command,env)

def migrate(variant,app,cluster,env):
    owner=endpoint(cluster,variant,"owner",env)
    if variant=="framework":
        cluster.sql("CREATE SCHEMA task_migrations; REVOKE ALL ON SCHEMA task_migrations FROM PUBLIC;",variant,variant+"_owner")
        for args in (["migrations:sync-metadata-storage"],["migrations:migrate","latest"]):
            run(app,["php","bin/migrate",*args,"--no-interaction"],owner)
    elif variant=="laravel":
        probe(variant,app,owner)
        run(app,["php","artisan","migrate","--force","--no-interaction"],owner)
    else:
        probe(variant,app,owner)
        cluster.sql("CREATE SCHEMA task_migrations; REVOKE ALL ON SCHEMA task_migrations FROM PUBLIC;",variant,variant+"_owner")
        run(app,["node","bin/migrate.mjs","up"],owner)

def seed(cluster,variant,reset=False):
    role=variant+"_owner"
    cluster.verify(variant,role)
    if reset:cluster.sql("TRUNCATE tasks RESTART IDENTITY;",variant,role)
    cluster.sql(FIXTURES,variant,role)

def signature(cluster,variant):
    role=variant+"_runtime"
    q=lambda sql:cluster.sql(sql,variant,role).stdout.strip()
    columns=q("""SELECT column_name,data_type,is_nullable,coalesce(column_default,''),is_identity,coalesce(identity_generation,'')
      FROM information_schema.columns WHERE table_schema='public' AND table_name='tasks' ORDER BY ordinal_position""")
    constraints=q("""SELECT pg_get_constraintdef(oid) FROM pg_constraint WHERE conrelid='public.tasks'::regclass ORDER BY pg_get_constraintdef(oid)""")
    rows=json.loads(q("""SELECT json_agg(json_build_object('id',id,'title',title,'completed',completed,'created_at',to_char(created_at AT TIME ZONE 'UTC','YYYY-MM-DD"T"HH24:MI:SS"Z"')) ORDER BY id) FROM tasks"""))
    check(rows==C["expected_rows"](),"Fixture digest/contents drift")
    return columns,constraints,hashlib.sha256(json.dumps(rows,sort_keys=True).encode()).hexdigest()

def locked_versions(app,variant):
    manifest=json.loads((PROFILE/"manifest.json").read_text())
    shared=manifest["shared"]
    expected={"@nuxt/ui":shared["nuxtUi"],"vue":shared["vue"],"tailwindcss":shared["tailwindcss"],"@playwright/test":shared["playwright"]}
    if variant in ("framework","laravel"):expected["@inertiajs/vue3"]=manifest["laravel"]["inertiaVue"]
    if variant=="nuxt":expected.update({"nuxt":manifest["nuxt"]["nuxt"],"nuxt-csurf":manifest["nuxt"]["csrf"],"pg":manifest["nuxt"]["pg"],"zod":manifest["nuxt"]["zod"],"node-pg-migrate":manifest["nuxt"]["migration"],**manifest["nuxt"]["securityOverrides"]})
    if variant=="laravel":expected.update({"vite":manifest["laravel"]["vite"],"laravel-vite-plugin":manifest["laravel"]["vitePlugin"],"@laravel/vite-plugin-wayfinder":manifest["laravel"]["wayfinderVite"]})
    for name,version in expected.items():
        check(json.loads((app/"node_modules"/name/"package.json").read_text())["version"]==version,"Installed package version drift: "+name)
    if variant=="laravel":
        lock=json.loads((app/"composer.lock").read_text())
        graph={p["name"]:p["version"].removeprefix("v") for key in ("packages","packages-dev") for p in lock[key]}
        for name,key in (("laravel/framework","framework"),("inertiajs/inertia-laravel","inertiaLaravel"),("laravel/wayfinder","wayfinder")):
            check(graph[name]==manifest["laravel"][key],"Laravel lock drift: "+name)


def prepare(variant,app,env):
    locks={p:hashlib.sha256(p.read_bytes()).hexdigest() for p in (app/"composer.lock",app/"bun.lock") if p.is_file()}
    if variant=="framework":
        M1["install"](app,env,app.parents[1])
        run(app,["php","bin/types-generate","--check"],env)
    elif variant=="laravel":
        run(app,["composer","validate","--strict","--no-interaction"],env)
        run(app,["composer","install","--no-scripts","--no-plugins","--no-progress","--no-interaction"],env)
        run(app,["php","artisan","package:discover"],env)
        audit=run(app,["composer","--no-cache","audit","--locked","--no-interaction"],env)
        M1["verify_audit_output"](audit)
        run(app,["php","artisan","wayfinder:generate","--skip-database"],env)
    run(app,["bun","install","--frozen-lockfile"],env,timeout=180)
    run(app,["bun","run","build"],env,timeout=180)
    run(app,["bun","run","typecheck"],env,timeout=120)
    run(app,["bun","audit"],env)
    locked_versions(app,variant)
    check(all(hashlib.sha256(p.read_bytes()).hexdigest()==sha for p,sha in locks.items()),"Consumer lock changed")
    print("Frozen versions and lock digests PASS",flush=True)

def acceptance(variant,app,env):
    scenarios=set()
    def mark(name):
        check(name not in scenarios,"Duplicate mandatory scenario "+name)
        scenarios.add(name);print("PASS",name,flush=True)
    with disposable() as cluster:
        check(cluster.sql("SHOW server_version;").stdout.strip().split()[0]==json.loads((PROFILE/"manifest.json").read_text())["postgresql"],"PostgreSQL server version drift")
        # Comparison reference uses frozen SQL in an independent DB; framework itself uses migrations.
        reference = "laravel" if variant=="framework" else "framework"
        cluster.sql(SCHEMA,reference,reference+"_owner")
        seed(cluster,reference)
        expected=signature(cluster,reference)
        migrate(variant,app,cluster,env)
        seed(cluster,variant)
        actual=signature(cluster,variant)
        check(actual==expected,"Semantic schema/fixture drift")
        mark("seed-schema")
        print("Fixture digest",actual[-1],flush=True)
        runtime=endpoint(cluster,variant,"runtime",env)
        wrong=dict(runtime, **({"TASKS_DB_MARKER":"0"*32} if variant=="framework" else {"PROFILE_DB_MARKER":"0"*32}))
        try:probe(variant,app,wrong)
        except AssertionError as error:
            check(variant=="framework" and str(error)=="Expected owned Tasks DB","Wrong target unrelated failure")
        except subprocess.CalledProcessError as error:
            check(variant!="framework" and error.returncode==1 and error.output.strip().endswith("Wrong owned target"),"Wrong marker unrelated failure")
        else:raise AssertionError("Wrong target marker accepted")
        probe(variant,app,runtime)
        if variant=="laravel":run(app,["php","artisan","test"],runtime)
        probe(variant,app,runtime,"rollback")
        seed(cluster,variant,reset=True)
        mark("rollback-recovery")
        with S["serve"](variant,app,runtime):
            count,observed=C["http_contract"](variant,S["BASE"],cluster)
            scenarios.update(observed)
        check(int(cluster.sql("SELECT count(*) FROM tasks",variant,variant+"_runtime").stdout)==count,"HTTP writes drift")
        with S["serve"](variant,app,runtime):
            client=C["Client"](S["BASE"],variant);client.initialize()
            check(client.get(21)[1]["completed"] is True,"Restart lost mutation")
        mark("restart")
        seed(cluster,variant,reset=True)
        browser_before=C["snapshot"](cluster,variant)
        with S["serve"](variant,app,runtime):
            observed=S["browser"](app,runtime)
            scenarios.update(observed)
        browser_after=C["snapshot"](cluster,variant)
        check(len(browser_after)==21 and browser_after[:-1]==browser_before,"Browser changed unrelated rows")
        check(browser_after[-1]["id"]==21 and browser_after[-1]["completed"] is True
              and browser_after[-1]["title"]=="<img src=x onerror=window.profileAXss=1>","Browser completion missing")
        with S["serve"](variant,app,runtime):
            scenarios.update(S["browser"](app,runtime,"restart"))
        check(C["snapshot"](cluster,variant)==browser_after,"Browser restart changed rows")
        bad=dict(runtime, **({{"framework":"TASKS_DB_SOCKET","laravel":"DB_HOST","nuxt":"PROFILE_DB_HOST"}[variant]:"/tmp/profile-a-intentionally-absent-socket"}))
        with S["serve"](variant,app,bad,unavailable=True):
            client=C["Client"](S["BASE"],variant)
            status,_,body=client.request("GET","/api/tasks" if variant=="nuxt" else "/tasks",headers={"Accept":"application/json"})
            check(status==500,"DB unavailable did not return 500")
            lower=body.lower()
            forbidden=(b"sqlstate",b"stack trace",b"pdoexception",b"/tmp/profile-a-intentionally-absent-socket")
            check(not any(x in lower for x in forbidden),"Private DB error exposed")
            for key in ("TASKS_DB_PASSWORD","DB_PASSWORD","PROFILE_DB_PASSWORD"):
                if runtime.get(key):check(runtime[key].encode() not in body,"DB credential exposed")
        check(C["snapshot"](cluster,variant)==browser_after,"Unavailable DB changed rows")
        mark("db-unavailable")
        # A real wrong fixture must fail the same semantic gate, not a synthetic empty test.
        seed(cluster,variant,reset=True)
        cluster.sql("UPDATE tasks SET title='Wrong fixture' WHERE id=1",variant,variant+"_owner")
        try:signature(cluster,variant)
        except AssertionError as error:check(str(error)=="Fixture digest/contents drift","Unrelated negative failure")
        else:raise AssertionError("Wrong fixture accepted")
        mark("negative-control")
        mandatory=set(json.loads((PROFILE/"manifest.json").read_text())["mandatoryScenarios"])
        check(scenarios==mandatory,"Mandatory scenario drift: "+str(sorted(mandatory-scenarios)))
        print(variant,"mandatory scenarios",len(scenarios),flush=True)

def collateral_mutation(app,env):
    # Only called on the independent clean Nuxt copy after positive acceptance.
    path=app/"server/utils/database.ts"
    original=path.read_text()
    old="UPDATE tasks SET completed = TRUE WHERE id = $1 RETURNING id"
    new="WITH unrelated AS (UPDATE tasks SET completed = TRUE WHERE id = 1 AND id <> $1 AND EXISTS (SELECT 1 FROM tasks WHERE id = $1)) UPDATE tasks SET completed = TRUE WHERE id = $1 RETURNING id"
    check(original.count(old)==1,"Collateral mutation target drift")
    try:
        path.write_text(original.replace(old,new,1))
        run(app,["bun","run","build"],env,timeout=180)
        with disposable() as cluster:
            migrate("nuxt",app,cluster,env)
            seed(cluster,"nuxt")
            runtime=endpoint(cluster,"nuxt","runtime",env)
            probe("nuxt",app,runtime)
            with S["serve"]("nuxt",app,runtime):
                try:C["http_contract"]("nuxt",S["BASE"],cluster)
                except AssertionError as error:
                    check(str(error)=="Completion changed unrelated rows","Collateral mutation rejected for unrelated reason: "+str(error))
                else:raise AssertionError("Collateral SQL mutation accepted")
        print("PASS collateral-update mutation rejected for exact DB-state drift",flush=True)
    finally:
        path.write_text(original)


def main():
    parser=argparse.ArgumentParser()
    parser.add_argument("--variant",choices=VARIANTS)
    parser.add_argument("--smoke-existing",action="store_true",help="Targeted smoke only, not strict clean acceptance")
    args=parser.parse_args()
    INTEGRITY["verify_sources"]()
    variants=(args.variant,) if args.variant else VARIANTS
    for variant in variants:
        with tempfile.TemporaryDirectory(prefix="profile-a-") as directory:
            work=Path(directory)
            env=S["environment"](work)
            INTEGRITY["verify_tools"](env)
            app=ROOT/("examples/tasks" if variant=="framework" else "research/controls/"+variant)
            if not args.smoke_existing:
                if variant=="framework":
                    copied=work/"project";copied.mkdir();M1["copy_source"](copied);app=copied/"examples/tasks"
                else:
                    source=app;app=work/variant
                    shutil.copytree(source,app,ignore=shutil.ignore_patterns(*S["EXCLUDE"],".env",".env.*","auth.json","hot"))
                    for cache in (app/"bootstrap/cache").glob("*.php"):cache.unlink()
                prepare(variant,app,env)
            acceptance(variant,app,env)
            if variant=="nuxt" and not args.smoke_existing:collateral_mutation(app,env)
            print(variant,"SMOKE PASS" if args.smoke_existing else "clean gates PASS",flush=True)
    print("Profile A", "targeted smoke only" if args.smoke_existing else "clean functional/browser gate",flush=True)

if __name__=="__main__":
    M1["run_cli"](main)
