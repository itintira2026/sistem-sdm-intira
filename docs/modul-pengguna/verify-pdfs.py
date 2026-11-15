"""Optional local QA: pip install --target storage/framework/testing/pdf-tools pypdfium2 pypdf."""
from pathlib import Path
import sys, re, json, argparse
sys.path.insert(0, str(Path('storage/framework/testing/pdf-tools').resolve()))
import pypdfium2 as pdfium
from pypdf import PdfReader
from PIL import Image, ImageDraw

out = Path('storage/framework/testing/module-pdf-review')
out.mkdir(parents=True, exist_ok=True)
parser=argparse.ArgumentParser()
parser.add_argument('--role', action='append', choices=['fo','kadiv','am','korwil','direktur','staff','superadmin'])
parser.add_argument('--version')
args=parser.parse_args()
for file in Path('docs/modul-pengguna/output').glob('*.pdf'):
    role=file.stem.split('_')[2].lower()
    if args.version and not file.stem.endswith('_v'+args.version): continue
    if args.role and role not in args.role: continue
    reader = PdfReader(file)
    pdf = pdfium.PdfDocument(file)
    texts, thumbnails, issues = [], [], []
    links = sum(len(page.get('/Annots', [])) for page in reader.pages)
    page_ids = {page.indirect_reference.idnum for page in reader.pages}
    for page in reader.pages:
        for ref in page.get('/Annots', []):
            annotation = ref.get_object()
            destination = annotation.get('/Dest')
            if destination is None:
                destination = annotation.get('/A', {}).get('/D')
            if hasattr(destination, 'get_object'):
                destination = destination.get_object()
            if isinstance(destination, list):
                assert destination[0].idnum in page_ids, 'Broken internal table-of-contents link'
            elif destination is not None:
                assert destination in reader.named_destinations, f'Missing named destination: {destination!r}'
    for i, page in enumerate(pdf):
        textpage = page.get_textpage()
        text = textpage.get_text_range()
        texts.append(text)
        if len(text.strip()) < 50:
            issues.append(f'Page {i+1}: nearly blank')
        width, height = page.get_size()
        for n in range(textpage.count_chars()):
            char = textpage.get_text_range(n, 1)
            if not char.strip(): continue
            left, bottom, right, top = textpage.get_charbox(n)
            if left < 38 or right > width-37 or top > height-36 or bottom < 20:
                issues.append(f'Page {i+1}: outside print area ({left:.1f},{bottom:.1f},{right:.1f},{top:.1f}) {char!r}')
                break
        picture = page.render(scale=0.45).to_pil().convert('RGB')
        thumb = Image.new('RGB', (290, 412), '#e3e9e8')
        thumb.paste(picture, (8, 6))
        ImageDraw.Draw(thumb).text((12, 391), f'{i+1}', fill='#142b30')
        thumbnails.append(thumb)
        if i in [0, 1, 2, 3, 5, 7, 9, len(pdf)-1]:
            page.render(scale=1.25).to_pil().save(out/f'{file.stem}-p{i+1}.png')
    for start in range(0, len(thumbnails), 16):
        group = thumbnails[start:start+16]
        sheet = Image.new('RGB', (1160, 412*((len(group)+3)//4)), 'white')
        for j, thumb in enumerate(group): sheet.paste(thumb, ((j%4)*290,(j//4)*412))
        sheet.save(out/f'{file.stem}-sheet{start//16+1}.png')
    joined = '\n'.join(texts)
    html=file.with_suffix('.html').read_text(encoding='utf-8')
    expected_links=len(re.findall(r'href="#[^"]+"',html))
    assert '0' in joined and links == expected_links and links > 2
    assert all(abs(p.get_size()[0]-595.28)<1 and abs(p.get_size()[1]-841.89)<1 for p in pdf)
    (out/f'{file.stem}.txt').write_text('\n\n'.join(f'PAGE {i+1}\n{text}' for i,text in enumerate(texts)), encoding='utf-8')
    summary = {'file':file.name, 'pages':len(pdf), 'links':links, 'characters':len(joined), 'issues':issues,
               'page_characters':[len(t) for t in texts]}
    print(json.dumps(summary, ensure_ascii=False))
    assert not issues, issues
