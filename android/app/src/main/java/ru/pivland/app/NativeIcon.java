package ru.pivland.app;
import android.content.Context;
import android.graphics.*;
import android.view.View;

final class NativeIcon extends View {
    private final String kind; private int color; private final Paint p=new Paint(3);
    NativeIcon(Context c,String kind,int color){super(c);this.kind=kind;this.color=color;setImportantForAccessibility(IMPORTANT_FOR_ACCESSIBILITY_NO);}
    void tint(int c){color=c;invalidate();}
    private void line(Canvas c,float... xy){Path a=new Path();a.moveTo(xy[0],xy[1]);for(int i=2;i<xy.length;i+=2)a.lineTo(xy[i],xy[i+1]);c.drawPath(a,p);}
    @Override protected void onDraw(Canvas c){super.onDraw(c);float size=Math.min(getWidth(),getHeight());c.save();c.translate((getWidth()-size)/2,(getHeight()-size)/2);c.scale(size/24,size/24);p.setColor(color);p.setStyle(Paint.Style.STROKE);p.setStrokeWidth(1.7f);p.setStrokeCap(Paint.Cap.ROUND);p.setStrokeJoin(Paint.Join.ROUND);
      switch(kind){
       case "home":line(c,3,11,12,3,21,11);line(c,5,10,5,21,10,21,10,15,14,15,14,21,19,21,19,10);break;
       case "catalog":for(int x=3;x<=14;x+=11)for(int y=3;y<=14;y+=11)c.drawRoundRect(x,y,x+7,y+7,1.3f,1.3f,p);break;
       case "card":c.drawRoundRect(2,5,22,19,2,2,p);line(c,2,10,22,10);line(c,5,15,10,15);break;
       case "shops":Path a=new Path();a.moveTo(12,22);a.cubicTo(9,18,4,13,4,9);a.cubicTo(4,-1,20,-1,20,9);a.cubicTo(20,13,15,18,12,22);c.drawPath(a,p);c.drawCircle(12,9,2.7f,p);break;
       case "cabinet":c.drawCircle(12,7,3.8f,p);c.drawRoundRect(4,13,20,22,4,4,p);break;
       case "settings":c.drawCircle(12,5,1.1f,p);c.drawCircle(12,12,1.1f,p);c.drawCircle(12,19,1.1f,p);break;
       default:line(c,3,12,21,12);
      } c.restore();
    }
}