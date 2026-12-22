"""Genera semasa-elementor/diseno.json (estilos, menús y plantillas nativas de Elementor)."""
import json, os, hashlib, re, base64
AQUI = os.path.dirname(os.path.abspath(__file__)); PLUG = os.path.join(AQUI, '..', 'semasa-elementor')
COL = dict(verde='primary', negro='secondary', texto='text', naranja='accent', blanco='semblan', verdecl='semvcla', griscl='semgcla', naranjacl='semncla', borde='semborde')
TIP = dict(h2='primary', h3='secondary', body='text', label='accent', display='semdisp', bodyl='sembodl', bodys='sembods', overline='semover', card='semcard')
_n = [0]
def _id():
    _n[0] += 1; return hashlib.md5(f'semasa{_n[0]}'.encode()).hexdigest()[:7]
def px(v, u='px'): return {'unit': u, 'size': v, 'sizes': []}
def box(*a):
    if len(a) == 1: a = a * 4
    if len(a) == 2: a = (a[0], a[1], a[0], a[1])
    return dict(unit='px', top=str(a[0]), right=str(a[1]), bottom=str(a[2]), left=str(a[3]), isLinked=len(set(a)) == 1)
def gap(r, c=None):
    c = r if c is None else c
    return dict(column=str(c), row=str(r), isLinked=r == c, unit='px', size=r)
def img(n): return {'id': f'@id:{n}', 'url': f'@url:{n}'}
def ico(n): return {'value': img(n + '.svg'), 'library': 'svg'}
def link(u='#'): return {'url': u, 'is_external': '', 'nofollow': '', 'custom_attributes': ''}
def glob(s, c=None, t=None):
    g = s.setdefault('__globals__', {})
    for k, v in (c or {}).items(): g[k] = f'globals/colors?id={COL[v]}'
    for k, v in (t or {}).items(): g[k + '_typography'] = f'globals/typography?id={TIP[v]}'
    return s
def W(tipo, s): return dict(id=_id(), elType='widget', widgetType=tipo, isInner=False, settings=s, elements=[])
def C(hijos, dir='column', g=0, pad=0, bg=None, w=None, mob=None, boxed=False, **s):
    pad = pad if isinstance(pad, tuple) else (pad,)
    r = dict(content_width='boxed' if boxed else 'full', flex_direction=dir, flex_gap=g if isinstance(g, dict) else gap(g), padding=box(*pad))
    if w is not None:
        r['width'] = w if isinstance(w, dict) else px(w)
        if not isinstance(w, dict) and w <= 100: r['width_mobile'] = px(w)  # en móvil Elementor pondría 100 %
    if bg: glob(r, {'background_color': bg}); r['background_background'] = 'classic'
    r.update(s)
    if mob: r.update(mob)
    return dict(id=_id(), elType='container', isInner=True, settings=r, elements=hijos)
def S(hijos, py=(64, 64), bg=None, **s):
    """Sección a todo el ancho con contenido limitado a 1280 px."""
    dire = s.pop('flex_direction', 'column'); m = dict(padding_tablet=box(min(py[0], 56), 32, min(py[1], 56), 32), padding_mobile=box(min(py[0], 40), 20, min(py[1], 40), 20))
    c = C(hijos, dir=dire, boxed=True, pad=(py[0], 80, py[1], 80), bg=bg, mob=m, **s); c['isInner'] = False; return c
FULL = dict(width_mobile=px(100, '%')); FULLT = dict(width_tablet=px(100, '%'), **FULL)
def H(t, tip='h2', col='negro', tag='h2', **s): return W('heading', glob(dict(title=t, header_size=tag, **s), {'title_color': col}, {'typography': tip}))
def T(t, tip='body', col='texto', **s):
    return W('text-editor', glob(dict(editor=f'<p>{t}</p>', paragraph_spacing=px(0), **s), {'text_color': col}, {'typography': tip}))
def B(t, tipo='naranja', u='#', **s):
    fondo, txt = dict(naranja=('naranja', 'blanco'), claro=('blanco', 'verde'), linea=('blanco', 'negro'), verde=('verde', 'blanco'))[tipo]
    r = dict(text=t, link=link(u), background_background='classic', text_padding=box(12, 24), border_radius=box(6), _css_classes='sem-btn', **s)
    c = {'background_color': fondo, 'button_text_color': txt}
    if tipo == 'linea': r.update(border_border='solid', border_width=box(1.5)); c['border_color'] = 'negro'
    return W('button', glob(r, c, {'typography': 'label'}))
def A(t, col='verde', u='#', cls='', **s):
    """Enlace con flecha."""
    return W('button', glob(dict(text=t, link=link(u), selected_icon=ico('flecha'), icon_align='row-reverse', icon_indent=px(6), background_background='classic', background_color='#FFFFFF00', button_background_hover_background='classic', button_background_hover_color='#FFFFFF00',
        text_padding=box(0), border_radius=box(0), _css_classes=('sem-enlace ' + cls).strip(), **s), {'button_text_color': col, 'hover_color': col}, {'typography': 'label'}))
def I(n, size, **s): return W('icon', dict(selected_icon=ico(n), size=px(size), align='center', **s))
def IMG(n, w, **s): return W('image', dict(image=img(n), image_size='full', width=px(w), **s))
def cuadro(icono, lado, tam, bg, radio, **s):
    return C([I(icono, tam)], bg=bg, w=lado, min_height=px(lado), flex_justify_content='center', flex_align_items='center', border_radius=box(radio), _flex_size='none', **s)
def LI(items, **s): return W('icon-list', dict(icon_list=[dict(_id=_id(), text=t, link=link(u) if u else {'url': ''}, selected_icon=ico(i) if i else {'value': '', 'library': ''}) for t, u, i in items], **s))
def cabecera_sec(t, der, sub=None):
    izq = [H(t)] + ([T(sub)] if sub else [])
    return C([C(izq, g=6, w=px(70, '%'), mob=FULL), der], dir='row', g=gap(12, 24), flex_justify_content='space-between', flex_align_items='flex-end' if sub else 'center', flex_wrap='wrap')
def foto(n, velo, op, **s):
    return dict(background_background='classic', background_image=img(n), background_position='center center', background_size='cover', background_repeat='no-repeat', background_overlay_background='classic', background_overlay_color=velo, background_overlay_opacity=px(op), **s)

# ---------- Bloques comunes ----------
URL_P, URL_M = '@page:productos', '@page:madera'
FAM = [('Construcción', 'construccion', '#'), ('Climatización y calefacción', 'climatizacion', '#'), ('Jardín y terraza', 'jardin', '#'), ('Fachada y cubierta', 'fachada', '#'), ('Piscina', 'piscina', '#'), ('Madera', 'madera', URL_M)]
def familias():
    t = [C([H(n, 'card', 'blanco', 'h3', align='center', link=link(u))], w=350, min_height=px(250), pad=16, flex_justify_content='center', border_radius=box(14), overflow='hidden', css_classes='sem-tarjeta',
           width_tablet=px(31, '%'), min_height_tablet=px(200), width_mobile=px(100, '%'), min_height_mobile=px(180), _flex_shrink=1, _flex_size='custom', _flex_grow=0, **foto(f'familia-{f}.jpg', '#000000', .2)) for n, f, u in FAM]
    return C(t, dir='row', css_classes='sem-tres', g=gap(28, 60), flex_wrap='wrap', flex_justify_content='center', flex_gap_tablet=gap(20), flex_gap_mobile=gap(16))
def proyectos(py):
    def paso(n, t, d):
        return C([C([H(str(n), 'h3', 'blanco', 'span', align='center')], bg='naranja', w=40, min_height=px(40), flex_justify_content='center', flex_align_items='center', border_radius=box(20), _flex_size='none'),
                  C([H(t, 'label', 'negro', 'h3'), T(d, 'bodys')], g=2, w=px(100, '%'), _flex_size='custom', _flex_grow=1, _flex_shrink=1)], dir='row', g=16, pad=(16, 20), bg='blanco', border_radius=box(8), flex_align_items='center', flex_wrap='nowrap')
    izq = C([LI([('PROYECTOS LLAVE EN MANO · CLUB DE INSTALADORES LA OBRA', None, 'club')], icon_size=px(18), text_indent=px(8), **glob({}, {'text_color': 'verdecl'}, {'icon_typography': 'overline'})),
             H('Tu proyecto, de principio a fin', col='blanco'),
             T('Material de almacén e instaladores del Club de instaladores La Obra, coordinados por un único interlocutor. Tú nos cuentas la obra; nosotros la ponemos en marcha.', 'bodyl', 'verdecl'),
             C([B('Solicitar presupuesto'), B('Únete al Club de instaladores', 'claro')], dir='row', g=12, flex_wrap='wrap')],
            g=16, w=px(100, '%'), flex_justify_content='center', _flex_size='custom', _flex_grow=1, _flex_shrink=1)
    der = C([paso(1, 'Cuéntanos tu proyecto', 'Reforma, obra nueva, fachada, piscina, climatización…'), paso(2, 'Te asignamos un instalador del Club', 'Profesionales de confianza que trabajan con nuestro material.'), paso(3, 'Material y obra coordinados', 'Un único presupuesto, entrega en obra y seguimiento.')],
            g=12, w=460, _flex_size='none', mob=FULLT)
    return S([C([izq, der], dir='row', g=56, pad=56, bg='verde', border_radius=box(12), flex_align_items='center', flex_direction_tablet='column', flex_gap_tablet=gap(32), padding_tablet=box(40), padding_mobile=box(28, 20))], (py, py))
def asesoramiento():
    def tar(ic, t, d, b):
        return C([ic, C([H(t, 'h3', tag='h3'), T(d), b], g=10, w=px(100, '%'), _flex_size='custom', _flex_grow=1, _flex_shrink=1)], dir='row', g=24, pad=32, bg='blanco', w=px(50, '%'), border_border='solid', border_width=box(1), border_radius=box(12), _flex_size='custom', _flex_grow=1, _flex_shrink=1, flex_wrap='nowrap', flex_align_items='flex-start',
                 mob=dict(flex_direction_mobile='column', padding_mobile=box(24, 20), **FULLT))
    a, b = tar(cuadro('formacion', 80, 40, 'verdecl', 12), 'Servicio de prescripción técnica', 'Asesoramiento completo para tu proyecto, ofreciéndote un trato profesional y cercano.', B('Solicitar asesoramiento', 'linea')), \
           tar(cuadro('casco-blanco', 80, 40, 'verde', 40), 'Venta consultiva con Mario de La Obra', 'Mario te ayuda a elegir el material, calcular cantidades y preparar tu pedido, en el almacén o a distancia.', B('Hablar con Mario'))
    for x in (a, b): glob(x['settings'], {'border_color': 'borde'})
    return S([C([H('ASESORAMIENTO', 'overline', 'naranja', 'span'), H('Oficio y consejo para tu proyecto'), T('Un equipo que viene del sector: te ayudamos a elegir la solución, calcular materiales y resolver dudas técnicas antes de comprar.', 'bodyl')], g=10),
              C([a, b], dir='row', g=24, flex_wrap='nowrap', flex_direction_tablet='column')], bg='naranjacl', flex_gap=gap(32))
def cab_categoria(migas, t, d, chips):
    items = [(n, u, 'chevron-gris' if i else None) for i, (n, u) in enumerate(migas)]
    return S([LI(items, view='inline', space_between=px(16), icon_size=px(14), text_indent=px(8), _css_classes='sem-migas', **glob({}, {'text_color': 'texto'}, {'icon_typography': 'bodys'})),
              C([C([H(t, 'display', tag='h1'), T(d, 'bodyl')], g=12, w=px(100, '%'), _flex_size='custom', _flex_grow=1, _flex_shrink=1),
                 LI([(c, None, i) for c, i in chips], _css_classes='sem-chips', icon_size=px(20), text_indent=px(10), space_between=px(10), _element_width='auto', _flex_size='none', **glob({}, {'text_color': 'negro'}, {'icon_typography': 'label'}))],
                dir='row', g=48, flex_align_items='center', flex_direction_tablet='column', flex_align_items_tablet='flex-start', flex_gap_tablet=gap(24))], (40, 40), 'verdecl', flex_gap=gap(20))

# ---------- Páginas ----------
def home():
    hero = S([C([H('MATERIAL Y OFICIO', 'overline', 'verdecl', 'span'), H('El almacén que conoce tu obra por su nombre', 'display', 'blanco', 'h1'),
                 T('Para lo que necesitas, donde lo necesitas, cuando lo necesitas.<br>Allí estaremos.', 'body', 'verdecl', typography_typography='custom', typography_font_family='Source Sans 3', typography_font_weight='400', typography_font_size=px(32), typography_line_height=px(36), typography_font_size_tablet=px(24), typography_line_height_tablet=px(30), typography_font_size_mobile=px(20), typography_line_height_mobile=px(26)),
                 C([B('Ver catálogo', u=URL_P), B('Hazte cliente profesional', 'claro')], dir='row', g=12, flex_wrap='wrap')],
                g=24, pad=(64, 56), min_height=px(419), flex_justify_content='center', border_radius=box(12), overflow='hidden', padding_tablet=box(48, 40), padding_mobile=box(40, 24), min_height_mobile=px(380), **foto('hero.jpg', '#208A59', .8))], (48, 48))
    del hero['elements'][0]['elements'][2]['settings']['__globals__']['typography_typography']
    pil = [W('icon-box', glob(dict(selected_icon=ico(i), view='stacked', shape='circle', title_text=t, description_text=d, title_size='h3', position='inline-start', position_mobile='inline-start', content_vertical_alignment='top', text_align='start', icon_space=px(16), title_bottom_space=px(4), icon_size=px(24), icon_padding=px(12), _flex_size='custom', _flex_grow=1, _flex_shrink=1, _element_width='initial', _element_custom_width=px(33, '%'), _element_custom_width_mobile=px(100, '%'), _css_classes='sem-pilar'),
            {'primary_color': 'blanco', 'title_color': 'negro', 'description_color': 'texto'}, {'title_typography': 'h3', 'description_typography': 'bodys'})) for i, t, d in
           [('paquete', 'Stock a pie de obra', 'Lo habitual, siempre disponible. Lo especial, pedido y avisado.'), ('camion', 'Entrega sin esperas', 'Recogida rápida en mostrador y reparto propio a obra.'), ('casco', 'Oficio y consejo', 'Equipo que viene del sector: cálculo de materiales y soluciones.')]]
    pilares = S([C(pil, dir='row', g=32, flex_wrap='nowrap', flex_direction_mobile='column', flex_gap_mobile=gap(24))], (56, 56), 'griscl')
    fam = S([cabecera_sec('Nuestras familias de productos', A('Ver todo', u=URL_P)), familias()], (40, 40), flex_gap=gap(28))
    SV = [('Transporte', 'Llevamos el material a pie de obra con nuestra flota propia.', 'transporte', 'verde'), ('Alquiler de maquinaria', 'Maquinaria y herramienta profesional por días o semanas.', 'maquinaria', 'blanco'),
          ('Gestión de residuos', 'Sacas, contenedores y GEOPIK para retirar el escombro de obra.', 'residuos', 'blanco'), ('Corte y canteado de tableros', 'Cortamos y canteamos tableros a tu medida en el almacén.', 'corte', 'naranja'),
          ('Marcaje de ropa', 'Personalizamos la ropa laboral con la imagen de tu empresa.', 'ropa', 'verde'), ('Servicio tintométrico', 'Pintura al color exacto que necesitas, preparada al momento.', 'tintometrico', 'blanco'),
          ('Financiación', 'Facilidades de pago para tu obra o tu negocio.', 'financiacion', 'blanco'), ('Carga directa', 'Carga rápida en el almacén para que no pierdas tiempo.', 'carga', 'naranja')]
    def serv(t, d, f, bg):
        o = bg != 'blanco'
        h = H(t, 'h3', 'blanco' if o else 'negro', 'h3', typography_typography='custom', typography_font_family='Archivo', typography_font_weight='600', typography_font_size=px(18), typography_line_height=px(26)); del h['settings']['__globals__']['typography_typography']
        c = C([C([h, T(d, 'body', 'blanco' if o else 'texto', _margin=box(0)), A('Saber más', 'blanco' if o else 'verde', cls='sem-abajo')], g=12, pad=(24, 40, 24, 25), padding_tablet=box(20, 16), padding_mobile=box(20, 16), w=px(59, '%'), flex_justify_content='center', _flex_size='custom', _flex_grow=1, _flex_shrink=1),
               C([], w=px(41, '%'), min_height=px(218), background_background='classic', background_image=img(f'servicio-{f}.jpg'), background_position='center center', background_size='cover', _flex_size='custom', _flex_grow=0, _flex_shrink=0)],
              dir='row', bg=bg, w=450, min_height=px(220), border_border='solid', border_width=box(1), border_radius=box(14), overflow='hidden', css_classes='sem-tarjeta', flex_wrap='nowrap', flex_align_items='stretch', width_tablet=px(48, '%'), width_mobile=px(100, '%'), flex_direction_mobile='row')
        glob(c['settings'], {'border_color': 'borde'})
        for e, mw in zip(c['elements'], (59, 41)): e['settings']['width_mobile'] = px(mw, '%')
        return c
    servicios = S([cabecera_sec('Servicios', A('Todos los servicios'), 'Más que material: todo lo que necesitas para que la obra no se pare.'),
                   C([serv(*x) for x in SV], dir='row', css_classes='sem-dos', g=gap(41, 90), flex_wrap='wrap', flex_justify_content='center', flex_gap_tablet=gap(20), flex_gap_mobile=gap(16))], (64, 64), flex_gap=gap(41))
    destino = 'La Obra Semasa, Calle Carpinteros, Villaviciosa de Odón'
    buscador = W('html', dict(html=f'''<form class="sem-tienda" action="https://www.google.com/maps/dir/" method="get" target="_blank" rel="noopener">
  <input type="hidden" name="api" value="1">
  <input type="hidden" name="destination" value="{destino}">
  <input type="text" name="origin" required placeholder="Código postal o población" aria-label="Código postal o población">
  <button type="submit">Buscar tienda</button>
</form>'''))
    mapa = C([W('google_maps', dict(address=destino, zoom=px(16), height=px(298), _css_classes='sem-mapa'))], w=560, border_border='solid', border_width=box(1), border_radius=box(12), overflow='hidden', _flex_size='none', mob=FULLT); glob(mapa['settings'], {'border_color': 'borde'})
    tiendas = S([C([C([H('NUESTROS ALMACENES', 'overline', 'verde', 'span'), H('Encuentra tu almacén Semasa'), T('Consulta horarios, productos y servicios de cada tienda.', 'bodyl'), buscador], g=16, w=px(100, '%'), flex_justify_content='center', _flex_size='custom', _flex_grow=1, _flex_shrink=1), mapa],
                   dir='row', g=48, flex_align_items='center', flex_direction_tablet='column', flex_gap_tablet=gap(32))], (64, 64), 'verdecl', _element_id='tiendas')
    return [hero, pilares, fam, servicios, proyectos(89), asesoramiento(), tiendas]
def productos():
    return [cab_categoria([('Inicio', '@page:inicio'), ('Productos', None)], 'Nuestras familias de productos', 'Desde materiales de construcción, elementos para construcción y mantenimiento de piscinas o productos para jardín y terraza.', [('Stock de productos', 'paquete'), ('Reparto propio a obra', 'camion')]),
            S([familias()], (110, 110)), proyectos(64), asesoramiento()]
def madera():
    SUB = [('Armarios a medida', 'armarios'), ('Cocinas', 'cocinas'), ('Puertas', 'puertas'), ('Suelos', 'suelos'), ('Escaleras', 'escaleras'), ('Frisos, listones y molduras', 'frisos'), ('Vigas y tableros', 'vigas'), ('Tratamiento de la madera', 'tratamiento'), ('Herramienta para la madera', 'herramienta')]
    tar = [C([H(n, 'card', 'blanco', 'h3', align='center'), A('Ver productos', 'blanco', align='center')], g=8, w=235, min_height=px(230), pad=(10, 16, 16, 16), flex_justify_content='center', border_radius=box(14), overflow='hidden', css_classes='sem-tarjeta', width_tablet=px(31, '%'), width_mobile=px(47, '%'), min_height_mobile=px(180), padding_mobile=box(10), **foto(f'madera-{f}.jpg', '#000000', .35)) for n, f in SUB]
    subs = S([cabecera_sec('Todo en madera', T('10 familias de producto')), C(tar, dir='row', g=gap(28, 24), flex_wrap='wrap', flex_justify_content='center', flex_gap_tablet=gap(20), flex_gap_mobile=gap(12))], (106, 106), flex_gap=gap(28))
    banner = S([C([cuadro('sierra-blanca', 80, 40, 'naranja', 12), C([H('SERVICIO EN MOSTRADOR', 'overline', 'naranja', 'span'), H('Corte y canteado a medida', col='blanco'), T('Trae tus medidas o envíalas online: cortamos y canteamos los tableros en el almacén para que lleguen listos a la obra.', 'bodyl', 'borde')], g=8, w=px(100, '%'), _flex_size='custom', _flex_grow=1, _flex_shrink=1), B('Pedir corte a medida', _flex_size='none')],
                 dir='row', g=40, pad=(40, 48), bg='negro', border_radius=box(12), flex_align_items='center', flex_direction_mobile='column', flex_align_items_mobile='flex-start', flex_gap_mobile=gap(24), padding_mobile=box(28, 20))], (0, 56))
    def prod(f, stock, cat, n):
        c = C([IMG(f'producto-{f}.jpg', 100, height=px(208)), C([H(stock, 'bodys', 'verde', 'span', _css_classes='sem-stock', _element_width='auto'), H(cat, 'overline', 'texto', 'span'), H(n, 'body', 'negro', 'h3')], g=8, pad=16)], bg='blanco', w=px(25, '%'), border_border='solid', border_width=box(1), border_radius=box(8), overflow='hidden', _flex_size='custom', _flex_grow=1, _flex_shrink=1, width_tablet=px(48, '%'), width_mobile=px(100, '%'), _flex_size_tablet='none')
        c['elements'][0]['settings'].update({'width': px(100, '%'), 'object-fit': 'cover'}); glob(c['settings'], {'border_color': 'borde'}); return c
    dest = S([cabecera_sec('Lo más pedido en madera', A('Ver todos los productos')),
              C([prod('tablero', 'En stock · recogida hoy', 'VIGAS Y TABLEROS', 'Tablero aglomerado crudo 244×122 cm, 19 mm'), prod('liston', 'En stock · recogida hoy', 'FRISOS, LISTONES Y MOLDURAS', 'Listón de pino cepillado 44×44 mm, 2,4 m'),
                 prod('viga', 'Bajo pedido · aviso en 48 h', 'VIGAS Y TABLEROS', 'Viga laminada de abeto 100×200 mm, 4 m'), prod('tablero', 'En stock · recogida hoy', 'VIGAS Y TABLEROS', 'Tablero contrachapado fenólico 250×125 cm, 18 mm')],
                dir='row', g=24, flex_wrap='nowrap', flex_align_items='stretch', flex_wrap_tablet='wrap')], (56, 56), 'griscl', flex_gap=gap(28))
    return [cab_categoria([('Inicio', '@page:inicio'), ('Productos', URL_P), ('Madera', None)], 'Madera', 'Tableros, vigas, listones, molduras y todo lo necesario para trabajar la madera en obra: precio de almacén, stock disponible y corte a medida en nuestro mostrador.', [('Corte y canteado en tienda', 'm-sierra'), ('Stock de tableros y vigas', 'paquete'), ('Reparto propio a obra', 'camion')]),
            subs, banner, dest, proyectos(64), asesoramiento()]
def header():
    top = S([C([T('Productos y servicios para tu obra · Asesoramiento técnico y proyectos llave en mano', 'bodys', 'blanco', hide_mobile='hidden-mobile', hide_tablet='hidden-tablet'),
                LI([('Encuéntranos', '@page:inicio#tiendas', 'ubicacion-blanco'), ('Nosotros', '#', None), ('Galería', '#', None), ('Blog', '#', None), ('Contacto', '#', None)], view='inline', space_between=px(24), space_between_mobile=px(12), icon_size=px(16), text_indent=px(6), icon_align_tablet='center', **glob({}, {'text_color': 'blanco'}, {'icon_typography': 'bodys'}))],
               dir='row', flex_justify_content='space-between', flex_align_items='center', flex_justify_content_tablet='center')], (10, 10), 'negro')
    busca = W('html', dict(html='''<form class="sem-buscar" role="search" action="@home" method="get">
  <input type="search" name="s" required placeholder="¿En qué puedo ayudarte?" aria-label="Buscar en la web">
  <button type="submit">Buscar</button>
</form>''', _flex_size='custom', _flex_grow=1, _flex_shrink=1, _css_classes='sem-buscar-caja'))
    tienda = W('icon-box', glob(dict(selected_icon=ico('ubicacion-negro'), title_text='Tiendas', description_text='', title_size='span', position='block-start', link=link('@page:inicio#tiendas'), icon_size=px(26), icon_space=px(4), title_bottom_space=px(0), text_align='center', _element_width='auto', _css_classes='sem-tiendas'), {'title_color': 'negro'}, {'title_typography': 'bodys'}))
    logo = IMG('logo.png', 198, link_to='custom', link=link('@home'), _element_width='auto', _flex_size='none', _css_classes='sem-logo')
    fila = S([C([logo, busca, tienda], dir='row', g=32, flex_align_items='center', flex_wrap='nowrap', flex_wrap_mobile='wrap', flex_justify_content_mobile='space-between', flex_gap_mobile=gap(12))], (20, 20), 'blanco')
    def nav(menu, clase, **x):
        return W('nav-menu', glob(dict(dict(menu=menu, layout='horizontal', align_items='start', pointer='none', submenu_icon={'value': 'fas fa-chevron-down', 'library': 'fa-solid'}, dropdown='tablet', full_width='stretch', toggle='burger', toggle_align='left',
            padding_horizontal_menu_item=px(0), padding_vertical_menu_item=px(0), menu_space_between=px(24), color_menu_item='#FFFFFF', color_menu_item_hover='#FFFFFF', color_menu_item_active='#FFFFFF', toggle_color='#FFFFFF', color_dropdown_item='#1D1D1B', background_color_dropdown_item='#FFFFFF', color_dropdown_item_hover='#208A59', background_color_dropdown_item_hover='#FFFFFF', padding_horizontal_dropdown_item=px(15), padding_vertical_dropdown_item=px(6), _css_classes=clase), **x), t={'menu_typography': 'label', 'dropdown_typography': 'label'}))
    productos = nav('semasa-principal', 'sem-menu sem-menu-prod', _flex_size='custom', _flex_grow=1, _flex_shrink=1)
    # dropdown='none': en móvil no se convierte en hamburguesa, queda como botón propio
    servicios = nav('semasa-servicios', 'sem-menu sem-menu-serv', dropdown='none', menu_space_between=px(0), _element_width='auto', _flex_size='none')
    barra = S([productos, servicios], (14, 14), 'verde', css_classes='sem-barra-menu', z_index=50, flex_direction='row', flex_wrap='nowrap', flex_align_items='center', flex_justify_content='space-between', flex_gap=gap(24))
    return [top, fila, barra]
def footer():
    def col(t, items): return C([H(t, 'h3', 'blanco', 'h2'), LI([(n, u, None) for n, u in items], space_between=px(10), **glob({}, {'text_color': 'borde', 'text_color_hover': 'blanco'}, {'icon_typography': 'body'}))], g=9, w=197, _flex_size='custom', _flex_grow=1, _flex_shrink=1, width_tablet=px(45, '%'), width_mobile=px(45, '%'))
    marca = C([IMG('logo-pie-provisional.png', 260, align='left', align_mobile='left'), T('Productos y servicios para la obra.<br>Material y oficio, con trato cercano.', 'body', 'borde'), IMG('sellos-pie-provisional.png', 250, align='left', align_mobile='left')], g=16, w=300, _flex_size='none', width_tablet=px(100, '%'), width_mobile=px(100, '%'))
    P = lambda *n: [(x, '#') for x in n]
    cols = C([marca, col('Productos', P('Construcción', 'Climatización y calefacción', 'Fachada y cubierta') + [('Madera', URL_M)] + P('Jardín y terraza', 'Piscinas')), col('Servicios', P('Transporte', 'Alquiler de maquinaria', 'Gestión de residuos', 'Corte y canteado de tableros', 'Financiación', 'Carga directa', 'Tintometría', 'Marcaje de ropa')),
              col('La Obra Semasa', P('Nosotros', 'Galería', 'Blog', 'Contacto')), col('Asesoramiento', P('Venta consultiva con Mario', 'Prescripción técnica', 'Club de instaladores La Obra'))], dir='row', g=48, flex_wrap='nowrap', flex_wrap_tablet='wrap', flex_wrap_mobile='wrap', flex_gap_tablet=gap(32), flex_gap_mobile=gap(28, 20))
    legal = C([T('© 2026 La Obra Semasa', 'bodys', 'borde', _element_width='auto'), LI([(n, '#', None) for n in ('Aviso legal', 'Privacidad', 'Cookies', 'Condiciones de venta')], view='inline', space_between=px(8), _element_width='auto', _css_classes='sem-legal', **glob({}, {'text_color': 'borde', 'text_color_hover': 'blanco'}, {'icon_typography': 'bodys'}))],
              dir='row', g=16, pad=(40, 0, 0, 0), flex_justify_content='space-between', flex_wrap='wrap', border_border='solid', border_width=box(1, 0, 0, 0), border_color='#6B6B67')
    pie = S([cols, legal], (56, 56), 'negro', flex_gap=gap(40))
    burbuja = C([H('¿Te ayudo con tu obra?', 'label', 'negro', 'span', link=link('#')), T('Soy Mario, de La Obra', 'bodys')], g=0, pad=(10, 16), bg='blanco', w=178, border_radius=box(12), hide_mobile='hidden-mobile', css_classes='sem-sombra', _flex_size='none')
    avatar = C([I('casco-blanco', 32, link=link('#'))], bg='verde', w=70, min_height=px(70), flex_justify_content='center', flex_align_items='center', border_border='solid', border_width=box(3), border_radius=box(35), css_classes='sem-sombra', _flex_size='none'); glob(avatar['settings'], {'border_color': 'blanco'})
    mario = C([burbuja, avatar], dir='row', g=9, w=257, flex_align_items='center', flex_justify_content='flex-end', flex_wrap='nowrap', position='fixed', _offset_orientation_h='end', _offset_x_end=px(20), _offset_orientation_v='end', _offset_y_end=px(20), z_index=90, mob=dict(width_mobile=px(70)))
    mario['isInner'] = False
    return [pie, mario]

# ---------- Menú ----------
def m(t, sub=None): return dict(t=t + (f'<small>{sub}</small>' if sub else ''))
TODO = dict(t='Ver todo', c='sem-todo')
MENU = [
 dict(t='Construcción', c='sem-ic sem-ic-ladrillo', h=[m('Material de obra', 'Áridos, cimentación y estructuras'), m('Morteros técnicos'), m('Impermeabilización y tratamiento de humedades'), m('Fachada y cubierta'), m('Ferretería industrial', 'Herramientas, maquinaria y fijaciones'), m('Pintura decorativa interior y accesorios para pintar'), m('PYL y aislamientos', 'Eficiencia energética'), m('Pavimentos y revestimientos', 'Porcelánicos'), m('Saneamientos y grifería', 'Mamparas'), m('Fontanería', 'Tuberías, piecería y sistemas'), m('Ropa laboral'), TODO]),
 dict(t='Climatización y calefacción', c='sem-ic sem-ic-termometro', h=[m(x) for x in ('Aire acondicionado', 'Aerotermia', 'Ventiladores', 'Electricidad', 'Biomasa', 'Pellets')] + [TODO]),
 dict(t='Fachada y cubierta', c='sem-ic sem-ic-casa', h=[m('SATE'), m('Losa'), m('Pintura de fachada'), m('Fachada ventilada'), m('Ventanas', 'Fachada y cubierta (Velux)'), m('Tejas'), m('Panel sándwich'), m('Paneles solares'), TODO]),
 dict(t='Madera', c='sem-ic sem-ic-listones', u=URL_M, h=[m(x) for x in ('Armarios a medida', 'Cocinas', 'Puertas', 'Suelos', 'Escaleras', 'Frisos, listones y molduras', 'Vigas y tableros', 'Corte y canteado', 'Tratamiento de la madera', 'Herramienta para la madera')] + [dict(TODO, u=URL_M)]),
 dict(t='Jardín y terraza', c='sem-ic sem-ic-arbol', h=[m('Pérgolas, porches y cenadores'), m('Celosías, vallas y ocultación', 'Cerramientos')] + [m(x) for x in ('Tarima exterior', 'Césped artificial', 'Áridos decorativos', 'Piedra natural', 'Riego y fitosanitario', 'Herramienta de jardín')] + [TODO]),
 dict(t='Piscinas', c='sem-ic sem-ic-olas', h=[m('Equipamiento para la piscina', 'Material para la filtración<br>Material para el exterior<br>Cloración y desinfección<br>Climatización para piscinas'), m('Revestimiento para la piscina', 'Revestimiento vítreo<br>Lámina PVC armada<br>Porcelánico'), m('Sistemas de impermeabilización', 'Vaso de piscina: morteros<br>Láminas de impermeabilización<br>Bandas de unión<br>Soluciones para juntas de movimiento'), m('Construcción y reparación', 'Piscinas enterradas'), TODO]),
]
MENU_SERV = [
 dict(t='Servicios', c='sem-servicios', h=[dict(m(t, s), c=f'sem-sv sem-sv-{i}') for t, s, i in [('Transporte', None, 'camion'), ('Alquiler de maquinaria', None, 'maquinaria'), ('Gestión de residuos', 'Sacas, contenedores y GEOPIK', 'residuos'), ('Financiación', None, 'tarjeta'), ('Corte y canteado de tableros', None, 'sierra'), ('Servicio tintométrico', None, 'paleta'), ('Marcaje de ropa', None, 'camiseta'), ('Prescripción técnica', 'Formación y asesoramiento', 'formacion'), ('Venta consultiva', 'Mario de La Obra', 'casco'), ('Carga directa', None, 'carretilla')]]),
]
# ---------- Estilos globales ----------
def tip(i, t, f, w, s, lh, ls=None, ts=None, ms=None, k=1.25):
    r = dict(_id=i, title=t, typography_typography='custom', typography_font_family=f, typography_font_weight=str(w), typography_font_size=px(s), typography_line_height=px(lh))
    r['typography_letter_spacing'] = px(ls or 0)
    for n, v in (('tablet', ts), ('mobile', ms)):
        if v: r[f'typography_font_size_{n}'] = px(v); r[f'typography_line_height_{n}'] = px(round(v * 1.18))
    return r
AR, SS = 'Archivo', 'Source Sans 3'
KIT = dict(
 system_colors=[dict(_id='primary', title='Verde', color='#208A59'), dict(_id='secondary', title='Negro', color='#1D1D1B'), dict(_id='text', title='Gris texto', color='#6B6B67'), dict(_id='accent', title='Naranja', color='#D56D0D')],
 custom_colors=[dict(_id='semblan', title='Blanco', color='#FFFFFF'), dict(_id='semvcla', title='Verde claro', color='#E2F0E8'), dict(_id='semgcla', title='Gris claro', color='#EEEFEC'), dict(_id='semncla', title='Naranja claro', color='#FAE9D9'), dict(_id='semborde', title='Borde', color='#D0D0CC')],
 system_typography=[tip('primary', 'H2', AR, 700, 32, 40, -.5, 28, 26), tip('secondary', 'H3', AR, 600, 20, 26), tip('text', 'Body', SS, 400, 16, 24), tip('accent', 'Label', SS, 600, 15, 20)],
 custom_typography=[tip('semdisp', 'Display', AR, 800, 52, 58, -1, 42, 34), tip('sembodl', 'Body L', SS, 400, 18, 26), tip('sembods', 'Body S', SS, 400, 14, 20), tip('semover', 'Overline', SS, 700, 13, 16, 1), tip('semcard', 'Tarjeta', AR, 600, 22, 26, None, None, 18)],
 container_width=px(1280), space_between_widgets=dict(column='0', row='0', isLinked=True, unit='px', size=0))
def datauri(n): return 'data:image/svg+xml;base64,' + base64.b64encode(re.sub(r'\s*\n\s*', '', open(f'{PLUG}/assets/{n}.svg').read()).encode()).decode()
def css():
    t = open(f'{AQUI}/estilos.css').read()
    return re.sub(r'@svg\(([\w-]+)\)', lambda x: f'url("{datauri(x[1])}")', t)
if __name__ == '__main__':
    d = dict(kit=KIT, css=css(), menus={'semasa-principal': dict(nombre='Semasa principal', items=MENU), 'semasa-servicios': dict(nombre='Semasa servicios', items=MENU_SERV)}, header=header(), footer=footer(), paginas=dict(inicio=dict(titulo='Inicio', el=home()), productos=dict(titulo='Productos', el=productos()), madera=dict(titulo='Madera', padre='productos', el=madera())))
    s = json.dumps(d, ensure_ascii=False, separators=(',', ':')); open(f'{PLUG}/diseno.json', 'w').write(s)
    falta = {x for x in re.findall(r'@(?:id|url):([\w.-]+)', s) if not os.path.exists(f'{PLUG}/assets/{x}')}
    print(len(s), 'bytes; faltan imágenes:', falta or 'ninguna')
