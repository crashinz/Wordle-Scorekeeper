"""Optional Windows build step for the embedded scorecard glyphs."""
import base64,json,zlib
from pathlib import Path
from PIL import Image,ImageFont,ImageDraw

glyphs={}
for size in (24,28,36,52,64):
    font=ImageFont.truetype('C:/Windows/Fonts/segoeuib.ttf',size)
    for char in ''.join(chr(i) for i in range(32,127))+'·♥—':
        if size==64 and not char.isdigit(): continue
        f=ImageFont.truetype('C:/Windows/Fonts/seguisym.ttf',size) if char=='♥' else font
        x,y,r,b=f.getbbox(char,anchor='ls')
        im=Image.new('L',(r-x,b-y))
        ImageDraw.Draw(im).text((-x,-y),char,font=f,anchor='ls',fill=255)
        glyphs[str(size)+char]=[x,y,r-x,b-y,round(f.getlength(char)),base64.b64encode(im.tobytes()).decode()]
blob=base64.b64encode(zlib.compress(json.dumps(glyphs).encode(),9)).decode()
p=Path(__file__).parent/'wordlebot/scorecard.php'
s=p.read_text(encoding='utf8').split('// Generated glyphs')[0]
p.write_text(s+"// Generated glyphs by build-card.py\nconst SCORE_GLYPHS = '"+blob+"';\n",encoding='utf8')