"""Common assertions; adapters translate protocol only."""
from pathlib import Path
from urllib.parse import quote
import json
import runpy

PROFILE = Path(__file__).resolve().parents[1]
Client = runpy.run_path(str(Path(__file__).with_name("http.py")))["Client"]
CASES = json.loads((PROFILE / "validation-cases.json").read_text())


def check(value, reason):
    if not value:
        raise AssertionError(reason)


def expected_rows():
    return [{"id":i, "title":f"Task {i:02}", "completed":i % 3 == 0,
             "created_at":f"2026-01-01T00:{i-1:02}:00Z"} for i in range(1,21)]


def wire(row):
    check(set(row) == {"id","title","completed","created_at"}, "Wire fields")
    check(type(row["id"]) is int and 0 < row["id"] <= 9007199254740991, "Wire id")
    check(type(row["completed"]) is bool and type(row["title"]) is str, "Wire scalars")
    check(type(row["created_at"]) is str and row["created_at"].endswith("Z") and len(row["created_at"]) == 20, "UTC timestamp")


def snapshot(cluster, variant):
    result = cluster.sql("""SELECT COALESCE(json_agg(json_build_object(
        'id', id, 'title', title, 'completed', completed,
        'created_at', to_char(created_at AT TIME ZONE 'UTC','YYYY-MM-DD"T"HH24:MI:SS"Z"'),
        'precise_timestamp', created_at::text) ORDER BY id),'[]'::json) FROM tasks""",
        variant, variant+"_runtime")
    return json.loads(result.stdout)


def http_contract(variant, base, cluster):
    scenarios=set()
    def mark(name):
        if name in scenarios: raise AssertionError("Duplicate scenario: "+name)
        scenarios.add(name);print("PASS",name,flush=True)
    state=lambda: snapshot(cluster,variant)
    def unchanged(before, reason):
        check(state()==before,reason)
    a, b = Client(base,variant), Client(base,variant)
    a.initialize(); b.initialize()
    initial=state()
    status, rows = a.get()
    check(status == 200 and rows == expected_rows(), "Seed wire drift")
    for row in rows: wire(row)
    check(a.get(3) == (200, rows[2]) and b.get() == (200, rows), "Detail/shared seed drift")
    unchanged(initial,"Read changed rows")
    mark("list-detail")

    def create(value, normalized):
        before=state()
        expected=before[-1]["id"]+1
        result=a.mutation(data={"title":value})
        check(a.success_id(result,expected,creating=True),"Create response drift")
        after=state()
        check(len(after)==len(before)+1 and after[:-1]==before,"Create changed unrelated rows")
        status,row=a.get(expected)
        wire(row)
        check(status==200 and row=={k:v for k,v in after[-1].items() if k!="precise_timestamp"}
              and row["id"]==expected and row["title"]==normalized and row["completed"] is False,"Create persisted data drift")
        unchanged(after,"Detail changed rows")

    create("  Common create  ","Common create")
    mark("create")
    for case in CASES["title_cases"]:
        if case["valid"]:
            create(case["input"],case["normalized"])
        else:
            before=state()
            result=a.mutation(data={"title":case["input"]})
            check(a.error_title(result),"Invalid title accepted: "+case["name"])
            unchanged(before,"Invalid title changed rows: "+case["name"])
    if variant in ("framework","laravel"):
        before=state()
        headers={"Accept":"application/json","Content-Type":"application/x-www-form-urlencoded","Referer":base+"/tasks",
                 ("X-CSRF-Token" if variant=="framework" else "X-XSRF-TOKEN"):a.token}
        result=a.request("POST","/tasks?title=QueryOnly",headers=headers,raw=b"")
        check(a.error_title(result),"Query-only title accepted")
        unchanged(before,"Query-only title changed rows")
    mark("invalid-title")
    for case in CASES["invalid_encoding_cases"]:
        raw=b'{"title":'+(b'"'+bytes.fromhex(case["input"])+b'"' if case["transport"]=="utf8_bytes_hex" else case["input"].encode())+b'}'
        before=state()
        result=a.mutation(raw=raw)
        check(result[0] in (400,422) or a.error_title(result),"Invalid encoding accepted: "+case["name"])
        unchanged(before,"Invalid encoding changed rows: "+case["name"])
    mark("invalid-encoding")
    invalid=[quote(case["input"],safe="") for case in CASES["id_cases"]
             if case["input"] and not (case["valid"] and case["input"] in ("1","20"))]
    for raw in dict.fromkeys(invalid+["1%20","1%0A","1%09","1%3Fignored","1%23fragment"]):
        before=state()
        check(a.get(raw)[0]==404,"Invalid/missing id GET: "+raw)
        check(a.mutation(id=raw)[0]==404,"Invalid/missing id POST: "+raw)
        unchanged(before,"Invalid id changed rows: "+raw)
    before=state()
    cluster.sql("INSERT INTO tasks(id,title,completed,created_at) VALUES (9007199254740991,'Max safe id',true,TIMESTAMPTZ '2026-01-01 03:00:00+03');",variant,variant+"_owner")
    status,row=a.get("9007199254740991")
    check(status==200 and row=={"id":9007199254740991,"title":"Max safe id","completed":True,"created_at":"2026-01-01T00:00:00Z"},"Max safe id/UTC mapping drift")
    cluster.sql("DELETE FROM tasks WHERE id=9007199254740991;",variant,variant+"_owner")
    unchanged(before,"Max safe id probe changed unrelated rows")
    mark("invalid-id")
    before=state()
    for token in (False,"wrong",b.token):
        check(a.mutation(id=21,token=token)[0] in (403,419),"CSRF accepted")
        check(a.get(21)[1]["completed"] is False,"CSRF changed selected task")
        unchanged(before,"CSRF changed rows")
    mark("csrf")
    expected=[dict(row,completed=True) if row["id"]==21 else row for row in before]
    for _ in range(2):
        check(a.success_id(a.mutation(id=21),21),"Completion failed")
        check(b.get(21)[1]["completed"] is True,"Completion not shared")
        unchanged(expected,"Completion changed unrelated rows")
    mark("complete-repeat")
    check(a.error_title(a.mutation(data={"title":""})),"Missing validation error")
    check(b.get()[0]==200,"Independent session failed")
    if variant != "nuxt":
        check(not json.loads(b.last[2])["props"]["errors"],"Validation errors leaked across sessions")
    unchanged(expected,"Invalid write changed rows")
    mark("shared-db-isolated-session")
    status,headers,body=a.request("GET","/tasks",headers={"Host":"invalid.example"})
    check(status==400,"External host accepted")
    check("invalid.example" not in headers.get("location",""),"External redirect")
    if variant!="nuxt":
        header={"Accept":"text/html","Content-Type":"application/json","Referer":"https://invalid.example/",
                ("X-CSRF-Token" if variant=="framework" else "X-XSRF-TOKEN"):a.token}
        result=a.request("POST","/tasks",headers=header,data={"title":""})
        check(result[0] in (302,303,422) and "invalid.example" not in result[1].get("location",""),"External validation redirect accepted")
    unchanged(expected,"Invalid host/redirect changed rows")
    mark("host-redirect")
    check(any("<" in row["title"] for row in a.get()[1]) and any("DROP" in row["title"].upper() for row in a.get()[1]),"Literal data lost")
    unchanged(expected,"List changed rows")
    mark("xss-sql-literal")
    return len(expected), scenarios
