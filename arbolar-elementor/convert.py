import json, re, random, sys, os
from bs4 import BeautifulSoup, NavigableString, Tag

NAVY = "#1E2E5C"
random.seed(7)
def eid(): return "%07x" % random.getrandbits(28)

def sty(tag):
    d = {}
    for part in (tag.get("style") or "").split(";"):
        if ":" in part:
            k, v = part.split(":", 1); d[k.strip().lower()] = v.strip()
    return d

def px(v):
    m = re.match(r"(-?[\d.]+)px", v or ""); return float(m.group(1)) if m else None

def box(v):
    vals = [px(x) or 0 for x in v.split()]
    if len(vals) == 1: vals *= 4
    elif len(vals) == 2: vals = [vals[0], vals[1], vals[0], vals[1]]
    elif len(vals) == 3: vals = [vals[0], vals[1], vals[2], vals[1]]
    t, r, b, l = [str(int(x)) for x in vals]
    return {"unit": "px", "top": t, "right": r, "bottom": b, "left": l, "isLinked": len(set([t, r, b, l])) == 1}

def color(v):
    if not v: return None
    v = v.strip()
    if v == "#fff": return "#FFFFFF"
    return v

CLASS_STYLES = {
    "wrap": {"max-width": "1280px"},
    "circle": {"border-radius": "50%", "display": "flex", "align-items": "center", "justify-content": "center"},
    "img-ph": {"background": "#eef1f7", "border-radius": "12px"},
    "check-dot": {"width": "22px", "height": "22px", "border-radius": "50%", "background": NAVY, "display": "flex", "align-items": "center", "justify-content": "center"},
    "feat-item": {"display": "flex", "gap": "12px", "align-items": "flex-start"},
}

def full_style(tag):
    d = {}
    for c in tag.get("class") or []:
        d.update(CLASS_STYLES.get(c, {}))
    d.update(sty(tag)); return d

def typo(s, prefix="typography"):
    o = {}
    if "font-size" in s and px(s["font-size"]):
        o[prefix + "_typography"] = "custom"
        o[prefix + "_font_size"] = {"unit": "px", "size": px(s["font-size"]), "sizes": []}
    if "line-height" in s:
        try:
            o[prefix + "_typography"] = "custom"
            o[prefix + "_line_height"] = {"unit": "em", "size": float(s["line-height"]), "sizes": []}
        except ValueError: pass
    if "letter-spacing" in s:
        m = re.match(r"(-?[\d.]*)em", s["letter-spacing"])
        if m and m.group(1):
            o[prefix + "_typography"] = "custom"
            o[prefix + "_letter_spacing"] = {"unit": "px", "size": round(float(m.group(1)) * (px(s.get("font-size")) or 16), 2), "sizes": []}
    if s.get("font-style") == "italic": o[prefix + "_font_style"] = "italic"; o[prefix + "_typography"] = "custom"
    if "font-weight" in s: o[prefix + "_font_weight"] = s["font-weight"]; o[prefix + "_typography"] = "custom"
    return o

def spacing(s):
    o = {}
    if "margin-bottom" in s and px(s["margin-bottom"]):
        o["_margin"] = {"unit": "px", "top": "0", "right": "0", "bottom": str(int(px(s["margin-bottom"]))), "left": "0", "isLinked": False}
    if "margin-top" in s and px(s["margin-top"]):
        o.setdefault("_margin", {"unit": "px", "top": "0", "right": "0", "bottom": "0", "left": "0", "isLinked": False})["top"] = str(int(px(s["margin-top"])))
    return o

def widget(wtype, settings):
    return {"id": eid(), "elType": "widget", "widgetType": wtype, "settings": settings, "elements": [], "isInner": False}

def inherited_color(tag):
    t = tag
    while t is not None and isinstance(t, Tag):
        c = full_style(t).get("color")
        if c and c != "inherit": return color(c)
        if t.name == "section" or t.name == "footer": break
        t = t.parent
    return None

def opacity_color(tag, c):
    s = full_style(tag)
    if c and c.upper() in ("#FFFFFF", "#FFF") and "opacity" in s:
        return "rgba(255,255,255,%s)" % s["opacity"]
    return c

def heading(tag):
    s = full_style(tag)
    st = {"title": tag.decode_contents().strip(), "header_size": tag.name,
          "typography_font_family": "Alatsi", "typography_font_weight": "400"}
    st.update(typo(s)); st["typography_typography"] = "custom"
    c = inherited_color(tag)
    if c: st["title_color"] = c
    st.update(spacing(s))
    return widget("heading", st)

def text(tag, inner=None):
    s = full_style(tag)
    html = inner if inner is not None else tag.decode_contents().strip()
    if tag.name != "p": html = "<p>%s</p>" % html
    st = {"editor": html, "typography_font_family": "Libre Franklin"}
    st.update(typo(s)); st["typography_typography"] = "custom"
    c = opacity_color(tag, inherited_color(tag))
    if c: st["text_color"] = c
    if s.get("text-align"): st["align"] = s["text-align"]
    st.update(spacing(s))
    return widget("text-editor", st)

def button(tag):
    s = full_style(tag); cls = tag.get("class") or []
    bg, fg, border = NAVY, "#FFFFFF", None
    if "btn-yellow" in cls: bg = "#D4A017"
    if "background" in s: bg = s["background"]
    if "color" in s: fg = color(s["color"])
    if "border" in s: border = s["border"]
    st = {"text": tag.get_text(strip=True), "link": {"url": "#", "is_external": "", "nofollow": ""},
          "typography_typography": "custom", "typography_font_family": "Libre Franklin",
          "typography_font_weight": "700", "typography_font_size": {"unit": "px", "size": 14, "sizes": []},
          "button_text_color": fg, "background_color": "transparent" if bg == "transparent" else color(bg),
          "border_radius": box(s.get("border-radius", "6px")),
          "text_padding": box(s.get("padding", "14px 28px"))}
    if bg == "transparent": st["background_background"] = "classic"
    if border:
        m = re.match(r"([\d.]+)px\s+solid\s+(.+)", border)
        if m:
            st["border_border"] = "solid"; st["border_width"] = box(m.group(1) + "px"); st["border_color"] = m.group(2)
    if s.get("align-self") == "flex-end": st["align"] = "right"
    st.update(spacing(s))
    return widget("button", st)

def image_ph(tag):
    s = full_style(tag)
    label = tag.get_text(" ", strip=True)
    st = {"image": {"url": "", "id": "", "alt": label, "source": "library"},
          "image_size": "full", "width": {"unit": "%", "size": 100, "sizes": []},
          "height": {"unit": "px", "size": 420 if "4/5" in s.get("aspect-ratio", "") else 300, "sizes": []},
          "object-fit": "cover", "_title": label,
          "image_border_radius": box(s.get("border-radius", "12px"))}
    return widget("image", st)

def svg_widget(tag):
    return widget("html", {"html": str(tag), "_title": "Icono"})

INLINE = {"strong", "em", "b", "i", "br", "span", "a", "small"}
def is_inline_only(tag):
    for c in tag.children:
        if isinstance(c, Tag):
            if c.name not in INLINE or (c.name == "a" and "btn" in (c.get("class") or [])): return False
            if c.name == "span" and c.find(["div", "svg"]): return False
    return True

def container_settings(tag, top=False):
    s = full_style(tag); st = {}
    disp = s.get("display", "")
    if disp == "grid":
        st["container_type"] = "grid"
        cols = s.get("grid-template-columns", "1fr")
        m = re.match(r"repeat\((\d+),\s*1fr\)", cols)
        if m: st["grid_columns_grid"] = {"unit": "fr", "size": int(m.group(1)), "sizes": []}
        elif cols.strip() == "1fr": st["grid_columns_grid"] = {"unit": "fr", "size": 1, "sizes": []}
        else: st["grid_columns_grid"] = {"unit": "custom", "size": cols, "sizes": []}
        st["grid_columns_grid_mobile"] = {"unit": "fr", "size": 1, "sizes": []}
        st["grid_rows_grid"] = {"unit": "fr", "size": 1, "sizes": []}
        st["grid_auto_flow"] = "row"
        g = px(s.get("gap", "0px")) or 0
        st["grid_gaps"] = {"column": str(int(g)), "row": str(int(g)), "isLinked": True, "unit": "px"}
        if s.get("align-items"): st["grid_align_items"] = s["align-items"]
    else:
        st["flex_direction"] = "row" if disp == "flex" and s.get("flex-direction", "row") == "row" else "column"
        if st["flex_direction"] == "row": st["flex_direction_mobile"] = "column" if not "circle" in (tag.get("class") or []) else "row"
        if "gap" in s:
            g = px(s["gap"]) or 0
            st["flex_gap"] = {"column": str(int(g)), "row": str(int(g)), "isLinked": True, "unit": "px", "size": g}
        else:
            st["flex_gap"] = {"column": "0", "row": "0", "isLinked": True, "unit": "px", "size": 0}
        if s.get("flex-wrap"): st["flex_wrap"] = s["flex-wrap"]
        if s.get("justify-content"): st["flex_justify_content"] = s["justify-content"]
        if s.get("align-items"): st["flex_align_items"] = s["align-items"]
    if "max-width" in s and px(s["max-width"]):
        st["content_width"] = "boxed"; st["boxed_width"] = {"unit": "px", "size": px(s["max-width"]), "sizes": []}
    else:
        st["content_width"] = "full"
    st["padding"] = box(s["padding"]) if "padding" in s else box("0px")
    if top: st["padding_mobile"] = {"unit": "px", "top": st["padding"]["top"] if int(st["padding"]["top"]) < 60 else "60", "right": "20", "bottom": st["padding"]["bottom"] if int(st["padding"]["bottom"]) < 60 else "60", "left": "20", "isLinked": False}
    bg = s.get("background") or s.get("background-color")
    if bg:
        if bg.startswith("linear-gradient"):
            cs = re.findall(r"#[0-9a-fA-F]{3,6}", bg)
            st.update({"background_background": "gradient", "background_color": cs[0], "background_color_b": cs[-1],
                       "background_gradient_type": "linear", "background_gradient_angle": {"unit": "deg", "size": 135, "sizes": []}})
        else:
            st.update({"background_background": "classic", "background_color": color(bg)})
    if "border" in s:
        m = re.match(r"([\d.]+)px\s+solid\s+(.+)", s["border"])
        if m: st.update({"border_border": "solid", "border_width": box(m.group(1) + "px"), "border_color": m.group(2)})
    if "border-left" in s:
        m = re.match(r"([\d.]+)px\s+solid\s+(.+)", s["border-left"])
        if m: st.update({"border_border": "solid", "border_width": {"unit": "px", "top": "0", "right": "0", "bottom": "0", "left": m.group(1), "isLinked": False}, "border_color": m.group(2)})
    if "border-radius" in s:
        r = s["border-radius"]
        st["border_radius"] = {"unit": "%", "top": "50", "right": "50", "bottom": "50", "left": "50", "isLinked": True} if r == "50%" else box(r)
    if "overflow" in s: st["overflow"] = "hidden"
    if "width" in s and px(s["width"]):
        st["width"] = {"unit": "px", "size": px(s["width"]), "sizes": []}
        st["min_height"] = {"unit": "px", "size": px(s.get("height", s["width"])), "sizes": []}
        st["_flex_size"] = "none"
    elif "flex" in s and s["flex"].startswith("1"):
        st["_flex_size"] = "grow"
    if "min-height" in s and px(s["min-height"]): st["min_height"] = {"unit": "px", "size": px(s["min-height"]), "sizes": []}
    if s.get("text-align"): pass
    st.update(spacing(s))
    return st

def convert_children(tag):
    out = []
    for c in tag.children:
        if isinstance(c, NavigableString):
            if c.strip() and not isinstance(c, type(None)) and c.__class__.__name__ == "NavigableString":
                out.append(widget("text-editor", {"editor": "<p>%s</p>" % c.strip()}))
            continue
        out.extend(convert(c))
    return out

def convert(tag, top=False):
    if not isinstance(tag, Tag): return []
    s = full_style(tag); cls = tag.get("class") or []
    if s.get("position") == "absolute" and s.get("inset") == "0": return []  # decorativo
    if tag.name in ("h1", "h2", "h3", "h4"): return [heading(tag)]
    if tag.name == "svg": return [svg_widget(tag)]
    if "img-ph" in cls: return [image_ph(tag)]
    if tag.name == "a" and "btn" in cls: return [button(tag)]
    if tag.name == "p": return [text(tag)]
    if tag.name == "ul":
        items = "".join("<li>%s</li>" % li.decode_contents() for li in tag.find_all("li"))
        w = text(tag, "<ul>%s</ul>" % items); w["settings"]["editor"] = "<ul>%s</ul>" % items; return [w]
    if tag.name in ("div", "span", "a", "li") and is_inline_only(tag) and tag.get_text(strip=True) and not ("circle" in cls or "check-dot" in cls):
        return [text(tag)]
    # contenedor
    el = {"id": eid(), "elType": "container", "isInner": not top, "settings": container_settings(tag, top), "elements": []}
    if ("circle" in cls or "check-dot" in cls) and is_inline_only(tag) and tag.get_text(strip=True):
        s2 = full_style(tag)
        w = widget("heading", {"title": tag.get_text(strip=True), "header_size": "div", "align": "center",
            "title_color": color(s2.get("color")) or "#FFFFFF", "typography_typography": "custom",
            "typography_font_family": "Libre Franklin", "typography_font_weight": "600",
            "typography_font_size": {"unit": "px", "size": px(s2.get("font-size")) or 17, "sizes": []},
            "typography_line_height": {"unit": "em", "size": 1, "sizes": []}})
        el["settings"].update({"flex_direction": "column", "flex_justify_content": "center", "flex_align_items": "center"})
        el["elements"] = [w]
    else:
        el["elements"] = convert_children(tag)
    # aplanar envoltorios triviales
    if not top and len(el["elements"]) == 1 and el["elements"][0]["elType"] == "container" and not any(k in el["settings"] for k in ("background_background", "border_border", "content_width_boxed", "width")) and el["settings"]["content_width"] == "full" and el["settings"]["padding"]["top"] == "0" and el["settings"]["padding"]["left"] == "0":
        inner = el["elements"][0]; inner["settings"].update(spacing(s)); return [inner]
    return [el]

def page(path, title):
    soup = BeautifulSoup(open(path, encoding="utf-8").read(), "html.parser")
    root = soup.find("x-dc")
    content = []
    for sec in root.find_all("section", recursive=False):
        txt = sec.get_text(" ", strip=True)
        if "Nota para el administrador" in txt: continue
        el = convert(sec, top=True)[0]
        el["settings"]["_title"] = sec_title(sec)
        content.append(el)
    return {"version": "0.4", "title": title, "type": "page", "page_settings": {"template": "elementor_header_footer"}, "content": content}

def sec_title(sec):
    prev = sec.previous_sibling
    while prev is not None and not (prev.__class__.__name__ == "Comment"):
        if isinstance(prev, Tag): break
        prev = prev.previous_sibling
    if prev is not None and prev.__class__.__name__ == "Comment": return prev.strip().title()
    h = sec.find(["h1", "h2", "h3"]); return h.get_text(strip=True) if h else "Sección"

if __name__ == "__main__":
    src, out = sys.argv[1], sys.argv[2]
    os.makedirs(out, exist_ok=True)
    pages = [("Colegios-Grupos", "Colegios y grupos"), ("Inmersion-Linguistica", "Inmersión lingüística en inglés"),
             ("Semanas-Azules", "Semanas Azules"), ("Multiactividad", "Programas multiactividad")]
    for f, t in pages:
        data = page(os.path.join(src, f + ".dc.html"), t)
        slug = f.lower()
        json.dump(data, open(os.path.join(out, "arbolar-%s.json" % slug), "w", encoding="utf-8"), ensure_ascii=False, indent=1)
        print(slug, len(data["content"]), [c["settings"]["_title"] for c in data["content"]])
