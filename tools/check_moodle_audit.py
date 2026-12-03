"""Report every finding and detect changes to Moodle 4.5.1's dev-only advisory baseline."""

import json
import sys
from pathlib import Path


BASELINE = {
    "phpunit/phpunit": {"PKSA-z3gr-8qht-p93v"},
    "symfony/config": {"PKSA-9myg-zzdn-22rg"},
    "symfony/dom-crawler": {"PKSA-5r1g-c7b7-y1zg"},
    "symfony/filesystem": {"PKSA-455j-x2ky-s2n8"},
    "symfony/http-client": {
        "PKSA-y31j-3k1p-67dc", "PKSA-yd1s-kk7g-k2j3", "PKSA-gfw6-4rnd-4533", "PKSA-4k7v-pfvw-nqvp",
    },
    "symfony/mime": {"PKSA-wtxr-p26d-nn42", "PKSA-2n2k-66v2-bwg3"},
    "symfony/polyfill-intl-idn": {"PKSA-dwsq-ppd2-mb1x"},
    "symfony/process": {"PKSA-rkkf-636k-qjb3", "PKSA-wws7-mr54-jsny"},
    "symfony/yaml": {
        "PKSA-nktx-f1n1-b4yd", "PKSA-xz3r-9gp4-4m1z", "PKSA-v5yj-8nmz-sk2q",
        "PKSA-ft77-7h5f-p3r6", "PKSA-b14r-zh1d-vdrc",
    },
}


def check(lock, report, status):
    findings = report["advisories"] or {}
    if status != int(bool(findings)):
        raise ValueError(f"Unexpected Composer audit exit status: {status}")
    if any(value for key, value in report.items() if key != "advisories"):
        raise ValueError("Composer reported additional, abandoned, or ignored findings")

    runtime = {package["name"] for package in lock["packages"]}
    dev = {package["name"] for package in lock["packages-dev"]}
    unexpected = []
    for package, advisories in findings.items():
        for advisory in advisories:
            identifier = advisory["advisoryId"]
            if package in runtime or package not in dev or identifier not in BASELINE.get(package, set()):
                unexpected.append(f"{package}: {identifier}")
    if unexpected:
        raise ValueError("Unreviewed or runtime advisories: " + ", ".join(unexpected))
    if findings:
        count = sum(len(items) for items in findings.values())
        print(f"::warning::{count} known advisories in the pinned CI-only Moodle development dependencies.")
    else:
        print("Composer reported no advisories.")


if __name__ == "__main__":
    lock_path, audit_path, status = sys.argv[1:]
    report_text = Path(audit_path).read_text(encoding="utf-8")
    print(report_text, flush=True)
    try:
        check(json.loads(Path(lock_path).read_text(encoding="utf-8")), json.loads(report_text), int(status))
    except (ValueError, KeyError, TypeError, AttributeError) as error:
        sys.exit(f"Moodle dependency audit failed: {error}")
