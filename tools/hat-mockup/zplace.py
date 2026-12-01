"""Place a Zakeke gallery embroidery on a Zakeke side photo exactly like the designer does (flat, centred in the print area),
but at full resolution. Front Dad Cap: ppcm 18.951, area x -113.7..113.7, y -86.6..17.6 (px from the image centre, 512 image)."""
import sys, os
import numpy as np
from PIL import Image, ImageFilter

d = sys.argv[1]
emb_path, out_path = sys.argv[2], sys.argv[3]
w_cm, tint = float(sys.argv[4]), tuple(int(sys.argv[5][i:i + 2], 16) for i in (0, 2, 4))
base = Image.open(os.path.join(d, '1-front.png')).convert('RGBA')
bg = Image.new('RGBA', base.size, (255, 255, 255, 255)); bg.alpha_composite(base)
S = 1200; k = S / base.width
big = bg.convert('RGB').resize((S, S), Image.LANCZOS).filter(ImageFilter.UnsharpMask(radius=1.2, percent=60, threshold=2))
ppcm = 18.951 * k
cx, cy = S / 2, S / 2 + (-86.6 + 104.2 / 2) * k
e = Image.open(emb_path).convert('RGBA')
ew = int(w_cm * ppcm); eh = int(e.height * ew / e.width)
e = e.resize((ew, eh), Image.LANCZOS)
E = np.array(e).astype(float)
# tint the white thread to the chosen colour, keep the stitch shading
E[..., :3] = E[..., :3] / 255.0 * np.array(tint)
B = np.array(big).astype(float)
x0, y0 = int(cx - ew / 2), int(cy - eh / 2)
reg = B[y0:y0 + eh, x0:x0 + ew]
a = E[..., 3:4] / 255.0
L = reg.mean(axis=2, keepdims=True); shade = np.clip(L / np.median(B[B.mean(axis=2) < 230].mean(axis=1)), 0.7, 1.1)
sh = (np.array(Image.fromarray(E[..., 3].astype(np.uint8)).filter(ImageFilter.GaussianBlur(1.5))).astype(float) / 255.0)[..., None] * 0.3
reg[:] = reg * (1 - sh)
reg[:] = reg * (1 - a) + np.clip(E[..., :3] * (0.85 + 0.15 * shade), 0, 255) * a
Image.fromarray(np.clip(B, 0, 255).astype(np.uint8)).save(out_path, quality=92)
print('ok', out_path, ew, eh)
