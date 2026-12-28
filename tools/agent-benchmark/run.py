"""Run deterministic MCP tasks against a local Jikan server, without an LLM."""
import argparse
import http.client
import json
import math
import os
import sys
import time


def search(query, **filters):
    return "search_anime", {"query": query, "limit": 5, **filters}


LOOKUP = ("get_anime", {"mal_id": 1})
TASKS = {
    "lookup": [LOOKUP],
    "title": [search("Cowboy Bebop")],
    "typo": [search("cowboy bebp")],
    "filter": [search("Cowboy Bebop", type="tv")],
    "season": [("get_seasonal_anime", {"year": 2024, "season": "winter", "limit": 5})],
    "relations": [("get_anime_relations", {"mal_id": 1})],
    "compare": [("compare_anime", {"ids": [1, 5114], "fields": ["title", "score"]})],
    "recovery": [("get_anime", {"mal_id": -1}), LOOKUP],
}


def matches(task, step, result):
    if task == "recovery" and step == 0:
        return result.get("isError") is True
    if result.get("isError"):
        return False
    data = result["structuredContent"]
    if task in ("lookup", "recovery"):
        return data["mal_id"] == 1 and data["title"] == "Cowboy Bebop"
    if task == "relations":
        return any(link["entry"] for link in data["data"])
    items = data["items"]
    if task == "season":
        return 0 < len(items) <= 5 and all(item["mal_id"] > 0 for item in items)
    ids = [item["mal_id"] for item in items]
    if task == "compare":
        return ids == [1, 5114] and all("score" in item for item in items)
    if task == "filter":
        return 1 in ids and all(item["type"] == "TV" for item in items)
    return 1 in ids


def attempt(task, port, key):
    start = time.perf_counter()
    size = calls = 0
    success = True
    for step, (name, arguments) in enumerate(TASKS[task]):
        conn = http.client.HTTPConnection("127.0.0.1", port, timeout=30)
        calls += 1
        try:
            body = json.dumps({"jsonrpc": "2.0", "id": calls, "method": "tools/call",
                               "params": {"name": name, "arguments": arguments}})
            conn.request("POST", "/mcp", body, {"Authorization": "Bearer " + key,
                         "Accept": "application/json", "Content-Type": "application/json"})
            response = conn.getresponse()
            raw = response.read()
            size += len(raw)
            rpc = json.loads(raw)
            if (response.status != 200 or rpc["id"] != calls
                    or not matches(task, step, rpc["result"])):
                success = False
        except (OSError, http.client.HTTPException, ValueError, KeyError, TypeError):
            success = False
        finally:
            conn.close()
    return success, calls, size, (time.perf_counter() - start) * 1000


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--port", type=int, default=8000)
    parser.add_argument("--runs", type=int, default=5)
    args = parser.parse_args()
    key = os.getenv("MCP_API_KEY")
    if not key or not 1 <= args.runs <= 100:
        parser.error("Set MCP_API_KEY and choose 1–100 runs")
    report = {}
    for task in TASKS:
        samples = [attempt(task, args.port, key) for _ in range(args.runs)]
        success, calls, sizes, ms = zip(*samples)
        times = sorted(ms)
        report[task] = {
            "success_rate": sum(success) / args.runs,
            "calls_per_task": sum(calls) / args.runs,
            "mean_response_bytes": round(sum(sizes) / args.runs),
            "estimated_tokens": round(sum(sizes) / (4 * args.runs)),
            "p50_ms": round(times[math.ceil(.50 * args.runs) - 1], 1),
            "p95_ms": round(times[math.ceil(.95 * args.runs) - 1], 1),
        }
    print(json.dumps({"version": 1, "runs": args.runs, "tasks": report}, indent=2))
    return int(any(row["success_rate"] < 1 for row in report.values()))


if __name__ == "__main__":
    sys.exit(main())
