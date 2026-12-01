"""Wrap embroidery files onto a plain cap photographed from front / side / back (Zakeke side images).
The crown is treated as a vertical cylinder: a design placed at azimuth theta0 (0 = front centre) is bent around it,
squeezed toward the silhouette and hidden where it turns away from the camera. Shading follows the cap's own light.
Views: alpha = 0 front, -90 = side with the brim on the left, +90 = side with the brim on the right, 180 = back."""
import sys, os, json, math
import numpy as np
from PIL import Image, ImageFilter
from scipy import ndimage

cfg = json.load(open(sys.argv[1], encoding='utf-8'))
root = os.path.dirname(os.path.abspath(sys.argv[1]))

def load_design(path, w_mm, h_mm):
    d = np.array(Image.open(os.path.join(root, path)).convert('RGBA')).astype(float)
    return d, d.shape[1] / w_mm, d.shape[0] / h_mm  # px per mm

def render(view):
    base = Image.open(os.path.join(root, view['image'])).convert('RGBA')
    bg = Image.new('RGBA', base.size, (255, 255, 255, 255)); bg.alpha_composite(base)
    B = np.array(bg.convert('RGB')).astype(float)
    H, W = B.shape[:2]
    L = B.mean(axis=2)
    mask = L < 238
    ys = np.where(mask.any(axis=1))[0]; top, bot = ys.min(), ys.max()
    alpha = math.radians(view['alpha'])
    for it in cfg['designs']:
        d, pxmm_x, pxmm_y = load_design(it['file'], it['w_mm'], it['h_mm'])
        # crown cylinder at the design's height: centre and radius from the cap outline on a reference row
        yc = top + it['y'][str(view['alpha'])] * (bot - top) if isinstance(it['y'], dict) else top + it['y'] * (bot - top)
        def span(fr):
            xs = np.where(mask[int(top + fr * (bot - top))])[0]; return xs.min(), xs.max()
        b0, b1 = span(view['scale_row'])          # the band: known real size -> px per mm
        ppmm = (b1 - b0) / 2 / view['R_mm']
        x0, x1 = span((yc - top) / (bot - top))   # the crown at the design's height: the cylinder we wrap on
        cx = (x0 + x1) / 2; R = (x1 - x0) / 2
        Rmm = R / ppmm
        th0 = math.radians(it['theta'])
        half_u = it['w_mm'] / 2; half_v = it['h_mm'] / 2
        # screen box to scan
        tilt = math.tan(math.radians(view.get('tilt', 0)))   # the band slopes in a 3/4 view
        xc_d = cx - R * math.sin(th0 - alpha)
        yy0, yy1 = int(yc - half_v * ppmm - abs(tilt) * R) - 2, int(yc + half_v * ppmm + abs(tilt) * R) + 3
        gy, gx = np.mgrid[yy0:yy1, int(cx - R):int(cx + R) + 1]
        s = (cx - gx) / R                    # = sin(theta - alpha)
        ok = np.abs(s) < 0.999
        phi = np.arcsin(np.clip(s, -0.999, 0.999))   # theta - alpha, facing branch
        theta = alpha + phi
        dth = (theta - th0 + math.pi) % (2 * math.pi) - math.pi
        u = dth * Rmm                       # mm along the surface from the design centre
        v = (gy - yc - (gx - xc_d) * tilt) / ppmm
        inside = ok & (np.abs(u) <= half_u) & (np.abs(v) <= half_v)
        if not inside.any():
            continue
        # sample the design (bilinear)
        du = (half_u - u) * pxmm_x; dv = (v + half_v) * pxmm_y
        samp = np.stack([ndimage.map_coordinates(d[..., c], [dv, du], order=1, mode='constant', cval=0) for c in range(4)], -1)
        facing = np.cos(phi)                # 1 facing the camera, 0 at the silhouette
        a = samp[..., 3] / 255.0 * inside * np.clip((facing - 0.08) / 0.25, 0, 1)
        region = B[yy0:yy1, int(cx - R):int(cx + R) + 1]
        shade = np.clip(L[yy0:yy1, int(cx - R):int(cx + R) + 1] / it.get('ref_L', np.median(L[mask])), 0.6, 1.1)[..., None]
        shade = shade * (0.75 + 0.25 * facing[..., None])
        thread = np.clip(samp[..., :3] * shade, 0, 255)
        # soft shadow under the thread so it sits on the fabric
        sh = ndimage.gaussian_filter(a, 1.4) * 0.25
        region[:] = region * (1 - sh[..., None])
        region[:] = region * (1 - a[..., None]) + thread * a[..., None]
    out = Image.fromarray(np.clip(B, 0, 255).astype(np.uint8))
    S = view.get('out_size', 1200)
    out = out.resize((S, S), Image.LANCZOS)
    out.save(os.path.join(root, view['out']), quality=92)
    print('ok', view['out'], 'R', int(R), 'cx', int(cx))

for v in cfg['views']:
    render(v)


