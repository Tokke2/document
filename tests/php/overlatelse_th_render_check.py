#!/usr/bin/env python3
"""Regression-test för TH (Trygg Hansa) överlåtelseavtal-adaptation.

Renderar TH-avtalet med testdata via PHP, läser den skapade PDF:en och
verifierar att varje värde läggs ut på samma rad som sin label (i TH-mallen).

TH-mallens label-rader (top_mm från toppen av A4):
  Namn=44.2, Personnummer=48.4, Försäkringsnummer=82.3, Skadenummer=86.5,
  Registreringsnummer=90.8, Namnförtydligande=247.4

FPDF's SetXY($xMm, $topMm) placerar textbaseline på top_mm; PyMuPDF-bbox-y0
är textens topp, så renderade värdar hamnar ~1.7mm efter label-toppen.
Tolerans ±3mm.
"""
import os
import subprocess
import sys
import pymupdf

ROOT = "/home/user/document"
PHP_RENDER = ROOT + "/tests/php/overlatelse_th_render_test.php"
OUTPUT = ROOT + "/pdf/_tmp_th_render_test.pdf"

EXPECTED = {
    "Test Förnamn Efternamn": 44.2,    # Namn
    "19900101-1234": 48.4,             # Personnummer
    "TH-12345678": 82.3,               # Försäkringsnummer
    "SK-998877": 86.5,                 # Skadenummer
    "ABC123": 90.8,                    # Registreringsnummer
    "Test Förnamn": 247.4,             # Namnförtydligande
}

proc = subprocess.run(
    ["npx", "--yes", "@php-wasm/cli", PHP_RENDER],
    cwd=ROOT, capture_output=True, text=True, timeout=120,
)
if proc.returncode != 0:
    print("RENDER FAILED", proc.stderr[-500:], file=sys.stderr)
    sys.exit(1)

doc = pymupdf.open(OUTPUT)
page = doc[0]
found = {}
for block in page.get_text("dict")["blocks"]:
    if block.get("type") != 0:
        continue
    for line in block["lines"]:
        for span in line["spans"]:
            txt = span["text"].strip()
            if not txt:
                continue
            top_mm = round(span["bbox"][1] * 0.3528, 1)
            for key in EXPECTED:
                if txt == key or txt.startswith(key):
                    found[key] = top_mm

passed = 0
failed = 0
for key, exp in EXPECTED.items():
    got = found.get(key)
    ok = got is not None and abs(got - exp) < 3.0
    if ok:
        passed += 1
        print(f"PASS {key}: top_mm={got} (label ~{exp})")
    else:
        failed += 1
        print(f"FAIL {key}: got={got} expected ~{exp}")

if os.path.exists(OUTPUT):
    os.unlink(OUTPUT)

print(f"\n{passed} passed, {failed} failed")
sys.exit(1 if failed else 0)
