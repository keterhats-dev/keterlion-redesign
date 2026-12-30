# 30.12, second round: palm on white / in white thread, OM white on black, OM black on hamra orange
Add-Type -AssemblyName System.Drawing
$d='C:\Keterlion-Redesign\mockups\embroidery-products\out-d'; $cw=440
$it=@(@('22597-88428','2א','Dad Cap לבן · דקל בחוט ירוק'),@('22604-88428','2ב','Dad Cap בז׳ · דקל בחוט לבן'),@('22565-88420','3','Dad Cap שחור · OM בחוט לבן'),@('22552-88420','5','בייסבול כתום חמרה · OM בחוט שחור'))
$f=New-Object Drawing.Font 'Arial',18,([Drawing.FontStyle]::Bold),([Drawing.GraphicsUnit]::Pixel); $fn=New-Object Drawing.Font 'Arial',30,([Drawing.FontStyle]::Bold),([Drawing.GraphicsUnit]::Pixel)
$fm=New-Object Drawing.StringFormat; $fm.FormatFlags='DirectionRightToLeft'; $fm.Alignment='Center'
$b=New-Object Drawing.Bitmap ($cw*4),1000; $g=[Drawing.Graphics]::FromImage($b); $g.Clear([Drawing.Color]::White); $g.InterpolationMode='HighQualityBicubic'; $g.TextRenderingHint='AntiAlias'
for($i=0;$i -lt 4;$i++){ $x=(3-$i)*$cw; $im=[Drawing.Image]::FromFile("$d\$($it[$i][0])-front.jpg"); $r=[Drawing.Image]::FromFile("$d\$($it[$i][0])-right.jpg")
 $g.DrawImage($im,$x+5,5,430,430); $g.DrawImage($r,$x+5,435,130,130); $g.DrawString($it[$i][1],$fn,[Drawing.Brushes]::Black,$x+380,5); $g.DrawString($it[$i][2],$f,[Drawing.Brushes]::Black,(New-Object Drawing.RectangleF ($x+135),480,300,60),$fm)
 $g.DrawImage($im,(New-Object Drawing.Rectangle ($x+10),580,420,410),(New-Object Drawing.Rectangle 350,290,500,488),[Drawing.GraphicsUnit]::Pixel); $im.Dispose(); $r.Dispose() }
$b.Save("$d\sheet-2.jpg",[Drawing.Imaging.ImageFormat]::Jpeg); $g.Dispose(); $b.Dispose()