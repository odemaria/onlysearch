"""Compiles languages/*.po into .mo files (no gettext tools needed).

Usage: python tools/make_mo.py
"""
import ast
import pathlib
import struct

ROOT = pathlib.Path(__file__).resolve().parent.parent


def parse_po(path):
    entries, msgid, msgstr, current = {}, None, None, None

    def flush():
        if msgid is not None and msgstr is not None:
            entries[msgid] = msgstr

    for raw in path.read_text(encoding="utf-8").splitlines():
        line = raw.strip()
        if not line or line.startswith("#"):
            continue
        if line.startswith("msgid "):
            flush()
            msgid, msgstr, current = ast.literal_eval(line[6:]), None, "id"
        elif line.startswith("msgstr "):
            msgstr, current = ast.literal_eval(line[7:]), "str"
        elif line.startswith('"'):
            value = ast.literal_eval(line)
            if current == "id":
                msgid += value
            else:
                msgstr += value
    flush()
    return entries


def write_mo(entries, path):
    keys = sorted(entries)
    ids = [k.encode("utf-8") for k in keys]
    strs = [entries[k].encode("utf-8") for k in keys]
    count = len(keys)
    header = 7 * 4
    ids_table = header
    strs_table = ids_table + count * 8
    data = strs_table + count * 8

    offsets, blob = [], b""
    for item in ids + strs:
        offsets.append((len(item), data + len(blob)))
        blob += item + b"\0"

    out = struct.pack("<IIIIIII", 0x950412DE, 0, count, ids_table, strs_table, 0, data)
    for length, offset in offsets:
        out += struct.pack("<II", length, offset)
    path.write_bytes(out + blob)


for po in sorted((ROOT / "languages").glob("*.po")):
    mo = po.with_suffix(".mo")
    entries = parse_po(po)
    write_mo(entries, mo)
    print(f"{mo.name}: {len(entries) - 1} textos")
