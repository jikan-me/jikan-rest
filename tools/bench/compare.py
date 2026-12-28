"""Compare warmed samples against the PR base on this runner."""
import json
import statistics
import sys

base, head = [json.load(open(path)) for path in sys.argv[1:]]
if base["store"] != head["store"]:
    sys.exit("Different providers")
failed = []
for metric, threshold in [("p95_ms", 1.6), ("reads_per_second", 0.65), ("peak_bytes", 1.3)]:
    before, after = [[s[metric] for s in r["samples"]] for r in (base, head)]
    if min(len(before), len(after)) < 5 or min(before + after) <= 0:
        sys.exit("Incomplete calibration")
    ratio = statistics.median(after) / statistics.median(before)
    noisy = statistics.pstdev(before) > 0.20 * statistics.mean(before)
    regression = ratio < threshold if threshold < 1 else ratio > threshold
    print(base["store"], metric, f"{ratio:.2f}x", "noisy baseline" if noisy else "calibrated")
    if regression and not noisy:
        failed.append(metric)
if failed:
    sys.exit("Regression in " + ", ".join(failed))
