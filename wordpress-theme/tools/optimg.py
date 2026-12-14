"""Recomprime imagenes pesadas de assets/ sin cambiar nombres ni proporciones.
   - .webp: desde el PNG original si existe (mismo nombre), si no desde el propio webp.
   - .jpg: recodifica progresivo.
   Solo reemplaza si el nuevo pesa <= 80% del actual. Uso: optimg.py <assets_dir> [--apply]"""
import os, sys, subprocess, tempfile, shutil
from PIL import Image
root = sys.argv[1]; apply = '--apply' in sys.argv
MIN = 120 * 1024          # solo archivos de mas de 120 KB
MAXDIM = 1600             # tope del lado mayor
WEBP_Q, JPG_Q = 74, 78
tot_old = tot_new = 0; rows = []
def same(a, b):
    # el PNG solo sirve de fuente si muestra la MISMA imagen que el webp publicado
    from PIL import ImageChops, ImageStat
    x = Image.open(a).convert('RGB').resize((96, 96)); y = Image.open(b).convert('RGB').resize((96, 96))
    return sum(ImageStat.Stat(ImageChops.difference(x, y)).mean) / 3 < 4.0
for dp, dn, fn in os.walk(root):
    if any(x in dp for x in ('/training', '/specs', '/fonts')): continue
    for f in sorted(fn):
        p = os.path.join(dp, f); ext = f.lower().rsplit('.', 1)[-1]
        if ext not in ('webp', 'jpg', 'jpeg'): continue
        old = os.path.getsize(p)
        if old < MIN: continue
        try:
            im = Image.open(p); w, h = im.size
        except Exception as e:
            rows.append((p, old, old, 'ERR ' + str(e))); continue
        scale = min(1.0, MAXDIM / max(w, h)); nw, nh = round(w * scale), round(h * scale)
        tmp = tempfile.mktemp(suffix='.' + ext)
        if ext == 'webp':
            src = p
            png = p[:-5] + '.png'
            if os.path.exists(png):
                pw, ph = Image.open(png).size
                if abs(pw / ph - w / h) < 0.01 and pw >= nw and same(png, p): src = png
            subprocess.run(['cwebp', '-quiet', '-q', str(WEBP_Q), '-m', '6', '-resize', str(nw), str(nh), src, '-o', tmp], check=True)
        else:
            im = im.convert('RGB')
            if scale < 1: im = im.resize((nw, nh), Image.LANCZOS)
            im.save(tmp, 'JPEG', quality=JPG_Q, optimize=True, progressive=True)
        new = os.path.getsize(tmp)
        if new <= old * 0.8:
            if apply: shutil.move(tmp, p)
            else: os.remove(tmp)
            rows.append((p, old, new, f'{w}x{h}->{nw}x{nh}')); tot_old += old; tot_new += new
        else:
            os.remove(tmp); rows.append((p, old, old, 'skip (sin ahorro)'))
for p, o, n, note in sorted(rows, key=lambda r: r[1] - r[2], reverse=True):
    print(f'{o//1024:6d} -> {n//1024:6d} KB  {os.path.relpath(p, root):55s} {note}')
print(f'TOTAL {tot_old/1048576:.1f} MB -> {tot_new/1048576:.1f} MB  ({"APLICADO" if apply else "simulacion"})')
