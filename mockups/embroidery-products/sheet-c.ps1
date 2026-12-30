Add-Type -AssemblyName System.Drawing
$d='C:\Keterlion-Redesign\mockups\embroidery-products\out-c'; $sp='C:\Users\zshne\AppData\Local\Temp\claude\s\845245042213\scratchpad'
$src=[IO.File]::ReadAllText('C:\Keterlion-Redesign\mockups\embroidery-products\index.html',[Text.Encoding]::UTF8)
$blk=[regex]::Match($src,'(?s)const TWENTY_C = \[(.*?)\n\];').Groups[1].Value
$items=[regex]::Matches($blk,"design: '(\d+)'.*?label: '([^']+)'")
$cw=440; $f=New-Object Drawing.Font 'Arial',17,([Drawing.FontStyle]::Bold),([Drawing.GraphicsUnit]::Pixel); $fn=New-Object Drawing.Font 'Arial',30,([Drawing.FontStyle]::Bold),([Drawing.GraphicsUnit]::Pixel)
$fm=New-Object Drawing.StringFormat; $fm.FormatFlags='DirectionRightToLeft'; $fm.Alignment='Center'
foreach($part in 0,1){
 $b=New-Object Drawing.Bitmap ($cw*5),1160; $g=[Drawing.Graphics]::FromImage($b); $g.Clear([Drawing.Color]::White); $g.InterpolationMode='HighQualityBicubic'; $g.TextRenderingHint='AntiAlias'
 $z=New-Object Drawing.Bitmap 1900,800; $h=[Drawing.Graphics]::FromImage($z); $h.InterpolationMode='HighQualityBicubic'
 for($i=0;$i -lt 10;$i++){ $m=$items[$part*10+$i]; $id=$m.Groups[1].Value; $lb=$m.Groups[2].Value; $p=(Get-ChildItem $d -Filter "*-$id-front.jpg")[0].FullName
  $x=(4-($i%5))*$cw; $y=[math]::Floor($i/5)*580
  $im=[Drawing.Image]::FromFile($p); $g.DrawImage($im,$x+5,$y+5,430,430)
  $r=[Drawing.Image]::FromFile(($p -replace 'front','right')); $g.DrawImage($r,$x+5,$y+440,130,130); $r.Dispose()
  $k=$lb.IndexOf([char]0xB7); $n=$lb.Substring(0,$k).Trim(); $t=$lb.Substring($k+1).Trim()
  $g.DrawString($n,$fn,[Drawing.Brushes]::Black,$x+385,$y+5)
  $g.DrawString($t,$f,[Drawing.Brushes]::Black,(New-Object Drawing.RectangleF ($x+135),($y+480),300,60),$fm)
  $h.DrawImage($im,(New-Object Drawing.Rectangle (($i%5)*380),([int][math]::Floor($i/5)*400),376,396),(New-Object Drawing.Rectangle 350,290,500,527),[Drawing.GraphicsUnit]::Pixel); $im.Dispose() }
 $b.Save("$d\sheet-$($part+1).jpg",[Drawing.Imaging.ImageFormat]::Jpeg); $z.Save("$d\closeup-$($part+1).jpg",[Drawing.Imaging.ImageFormat]::Jpeg); $g.Dispose();$h.Dispose();$b.Dispose();$z.Dispose() }
"ok $($items.Count)"
