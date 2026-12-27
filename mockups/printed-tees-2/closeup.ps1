# Close-ups of the small chest prints: a 220px window of the 1080px source, saved at 1000px.
param([string]$src,[string]$out)
Add-Type -AssemblyName System.Drawing
$c=[Drawing.Imaging.ImageCodecInfo]::GetImageEncoders() | Where-Object MimeType -eq 'image/jpeg'
$ep=New-Object Drawing.Imaging.EncoderParameters 1; $ep.Param[0]=New-Object Drawing.Imaging.EncoderParameter ([Drawing.Imaging.Encoder]::Quality),([long]88)
$t=@(@(1,550,342,'god-worker-white'),@(7,551,365,'see-all-good-grey'),@(9,543,351,'tfu-lavender'),@(11,547,356,'tfu-brown'),@(13,664,415,'piece-of-god-black'),@(15,539,349,'god-bless-lavender'),@(17,553,371,'klum-grey'),@(19,667,358,'flower-blue'),@(5,657,362,'lily-valley-white'))
foreach($r in $t){ $im=[Drawing.Image]::FromFile("$src\$($r[0]).png"); $b=New-Object Drawing.Bitmap 1000,1000; $g=[Drawing.Graphics]::FromImage($b); $g.InterpolationMode='HighQualityBicubic'; $g.PixelOffsetMode='HighQuality'
$g.DrawImage($im,(New-Object Drawing.Rectangle 0,0,1000,1000),(New-Object Drawing.Rectangle ($r[1]-110),($r[2]-110),220,220),[Drawing.GraphicsUnit]::Pixel)
$b.Save("$out\kl-tee-$($r[3])-closeup.jpg",$c,$ep); $g.Dispose(); $b.Dispose(); $im.Dispose() }
