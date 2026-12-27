# Printed tees, second folder (27.12.2026): pure white background, shirt centred at 90% of a 1200px square.
param([string]$src,[string]$out)
Add-Type -AssemblyName System.Drawing
Add-Type -ReferencedAssemblies System.Drawing -TypeDefinition @"
using System;using System.Drawing;using System.Drawing.Drawing2D;using System.Drawing.Imaging;using System.Collections.Generic;using System.Runtime.InteropServices;
public static class TeeClean{
 public static string Run(string src,string dst,int T){
  Bitmap b=new Bitmap(src);int w=b.Width,h=b.Height;Bitmap a=new Bitmap(w,h,PixelFormat.Format32bppArgb);using(Graphics g=Graphics.FromImage(a)){g.Clear(Color.White);g.DrawImage(b,new Rectangle(0,0,w,h));}b.Dispose();
  BitmapData d=a.LockBits(new Rectangle(0,0,w,h),ImageLockMode.ReadWrite,PixelFormat.Format32bppArgb);byte[] p=new byte[w*h*4];Marshal.Copy(d.Scan0,p,0,p.Length);
  // everything that is not background; the largest connected piece is the shirt
  int[] lab=new int[w*h];int best=0,bestN=0,cur=0;var st=new Stack<int>();
  for(int s=0;s<w*h;s++){if(lab[s]!=0||Math.Min(p[s*4],Math.Min(p[s*4+1],p[s*4+2]))>=T)continue;cur++;int n=0;lab[s]=cur;st.Push(s);
   while(st.Count>0){int i=st.Pop();n++;int x=i%w,y=i/w;for(int k=0;k<4;k++){int X=x+(k==0?1:k==1?-1:0),Y=y+(k==2?1:k==3?-1:0);if(X<0||Y<0||X>=w||Y>=h)continue;int j=Y*w+X;if(lab[j]==0&&Math.Min(p[j*4],Math.Min(p[j*4+1],p[j*4+2]))<T){lab[j]=cur;st.Push(j);}}}
   if(n>bestN){bestN=n;best=cur;}}
  // outside = reachable from the border without crossing the shirt
  bool[] o=new bool[w*h];Action<int> add=i=>{if(!o[i]&&lab[i]!=best){o[i]=true;st.Push(i);}};
  for(int x=0;x<w;x++){add(x);add((h-1)*w+x);}for(int y=0;y<h;y++){add(y*w);add(y*w+w-1);}
  while(st.Count>0){int i=st.Pop();int x=i%w,y=i/w;if(x>0)add(i-1);if(x<w-1)add(i+1);if(y>0)add(i-w);if(y<h-1)add(i+w);}
  int x0=w,x1=0,y0=h,y1=0;for(int i=0;i<w*h;i++){if(o[i]){p[i*4]=p[i*4+1]=p[i*4+2]=255;}else{int x=i%w,y=i/w;if(x<x0)x0=x;if(x>x1)x1=x;if(y<y0)y0=y;if(y>y1)y1=y;}}
  Marshal.Copy(p,0,d.Scan0,p.Length);a.UnlockBits(d);
  int bw=x1-x0+1,bh=y1-y0+1;double sc=1080.0/Math.Max(bw,bh);Bitmap r=new Bitmap(1200,1200,PixelFormat.Format24bppRgb);
  using(Graphics g=Graphics.FromImage(r)){g.Clear(Color.White);g.InterpolationMode=InterpolationMode.HighQualityBicubic;g.PixelOffsetMode=PixelOffsetMode.HighQuality;float W=(float)(bw*sc),H=(float)(bh*sc);g.DrawImage(a,new RectangleF((1200-W)/2,(1200-H)/2,W,H),new RectangleF(x0,y0,bw,bh),GraphicsUnit.Pixel);}
  a.Dispose();ImageCodecInfo c=null;foreach(var e in ImageCodecInfo.GetImageEncoders())if(e.MimeType=="image/jpeg")c=e;var ep=new EncoderParameters(1);ep.Param[0]=new EncoderParameter(System.Drawing.Imaging.Encoder.Quality,90L);r.Save(dst,c,ep);r.Dispose();
  return bw+"x"+bh+" scale "+sc.ToString("0.00");}
}
"@
$map=[ordered]@{'1'='god-worker-white-front';'2'='god-worker-white-back';'3'='heart-tree-white-front';'4'='heart-tree-white-back';'5'='lily-valley-white-front';'2b'='lily-valley-white-back';'7'='see-all-good-grey-front';'8'='see-all-good-grey-back';'9'='tfu-lavender-front';'10'='tfu-lavender-back';'11'='tfu-brown-front';'12'='tfu-brown-back';'13'='piece-of-god-black-front';'14'='piece-of-god-black-back';'15'='god-bless-lavender-front';'16'='god-bless-lavender-back';'17'='klum-grey-front';'18'='klum-grey-back';'19'='flower-blue-front';'20'='flower-blue-back';'21'='chai-black-front';'22'='chai-black-back'}
foreach($k in $map.Keys){ $n=$k -replace 'b',''; $T= if($map[$k] -match 'white'){251}else{232}; "$k $($map[$k]) " + [TeeClean]::Run("$src\$n.png","$out\kl-tee-$($map[$k]).jpg",$T) }
