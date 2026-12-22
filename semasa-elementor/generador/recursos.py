"""Prepara las imágenes exportadas de Figma para el plugin. Uso: recursos.py <carpeta_figma> <home.png>"""
import sys, re, glob, os
from PIL import Image
src, home = sys.argv[1:3]
out = os.path.join(os.path.dirname(__file__), '..', 'semasa-elementor', 'assets')
for f in glob.glob(src + '/*.png'):
    n = os.path.basename(f)[:-4]; im = Image.open(f)
    if n == 'logo':
        im.thumbnail((800, 800), Image.LANCZOS); im.save(f'{out}/logo.png', optimize=True)
    else:
        im = im.convert('RGBA'); fondo = Image.new('RGBA', im.size, 'white'); fondo.alpha_composite(im)
        fondo.convert('RGB').save(f'{out}/{n}.jpg', quality=88, optimize=True, progressive=True)
def svg(n, t):
    # fill="none" en cada trazo: Elementor pone fill al <svg> y taparía los iconos de línea
    t = re.sub(r'<path (?![^>]*fill=)', '<path fill="none" ', t)
    open(f'{out}/{n}.svg', 'w').write(t)
for f in glob.glob(src + '/*.svg'):
    n = os.path.basename(f)[:-4]
    if n in ('chevron2', 'chevron-blanco', 'flecha-blanca'): continue
    t = open(f).read()
    if n == 'flecha-verde': n, t = 'flecha', t.replace('#208A59', 'currentColor')
    svg(n, t)
s = open(src + '/m-sierra.svg').read()
svg('sierra-blanca', s.replace('#208A59', '#FFFFFF').replace('stroke-width="2"', 'stroke-width="1.1"'))
svg('chevron-gris', open(src + '/chevron-blanco.svg').read().replace('#E2F0E8', '#6B6B67').replace('M3.5 5.25L7 8.75L10.5 5.25', 'M5.25 3.5L8.75 7L5.25 10.5'))
# PROVISIONALES: recorte de la captura hasta poder exportar los originales de Figma
h = Image.open(home).convert('RGB')
h.crop((80, 4326, 340, 4430)).save(f'{out}/logo-pie-provisional.png', optimize=True)
h.crop((96, 4500, 346, 4560)).save(f'{out}/sellos-pie-provisional.png', optimize=True)
