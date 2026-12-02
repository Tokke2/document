'use strict';
// Exercises the real stroke renderer and rasterizes its recorded operations with
// sharp. This is not a substitute for touch and Apple Pencil testing on an iPad.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const sharp = require('sharp');
const code = fs.readFileSync('assets/signature_pad.js','utf8');
function setup(fit) {
    const listeners = {}, stack = []; let rect = {left:0,top:0,width:400,height:100};
    let transform = [1,1,0,0], path = null, marks = [];
    const ctx = {
        save(){stack.push(transform.slice());}, restore(){transform=stack.pop();},
        setTransform(a,b,c,d,e,f){transform=[a,d,e,f];}, clearRect(){marks=[];}, fillRect(){},
        beginPath(){path={};}, moveTo(x,y){path.from=[x,y];}, lineTo(x,y){path.to=[x,y];},
        arc(x,y,r){path.circle=[x,y,r];},
        stroke(){marks.push({kind:'line', ...path, width:this.lineWidth, matrix:transform.slice()});},
        fill(){marks.push({kind:'circle', ...path, matrix:transform.slice()});},
    };
    const canvas = {width:800,height:200,style:{}, getContext(){return ctx;},
        getBoundingClientRect(){return rect;}, addEventListener(k,fn){listeners[k]=fn;}, setPointerCapture(){}, hasPointerCapture(){return false;}};
    const window={requestAnimationFrame(fn){fn();},addEventListener(){}};
    vm.runInNewContext(code,{window});
    const pad=window.TadegaSignaturePad.attach(canvas,{fitInkToCanvas:fit,color:'#1a3f96',baseWidthCssPx:2.6,background:null});
    let time=0;
    function ev(type,x,y){return {type,clientX:x,clientY:y,timeStamp:time+=16,pressure:.5,pointerType:'pen',pointerId:1,isPrimary:true,button:0,cancelable:true,preventDefault(){}};}
    function stroke(points){listeners.pointerdown(ev('pointerdown',...points[0])); for(const p of points.slice(1,-1)) listeners.pointermove(ev('pointermove',...p)); listeners.pointerup(ev('pointerup',...points.at(-1)));}
    return {canvas,pad,stroke,marks:()=>marks,resize(w,h){rect={left:0,top:0,width:w,height:h};pad.resize();}};
}
async function check(points, label) {
    const c=setup(true); c.stroke(points);
    const marks=c.marks(); assert(marks.length,label); const m=marks[0].matrix;
    assert.equal(m[0],m[1],`${label}: uniform scale`);
    let svg=`<svg xmlns="http://www.w3.org/2000/svg" width="${c.canvas.width}" height="${c.canvas.height}">`;
    for(const mark of marks){const [sx,sy,tx,ty]=mark.matrix;
        if(mark.kind==='line') { const [x1,y1]=mark.from,[x2,y2]=mark.to; svg+=`<line x1="${x1*sx+tx}" y1="${y1*sy+ty}" x2="${x2*sx+tx}" y2="${y2*sy+ty}" stroke="#1a3f96" stroke-width="${mark.width*sx}" stroke-linecap="round"/>`; }
        else {const [x,y,r]=mark.circle; svg+=`<circle cx="${x*sx+tx}" cy="${y*sy+ty}" r="${r*sx}" fill="#1a3f96"/>`;}
    }
    const {data,info}=await sharp(Buffer.from(svg+'</svg>')).ensureAlpha().raw().toBuffer({resolveWithObject:true});
    let ink=0;for(let y=0;y<info.height;y++)for(let x=0;x<info.width;x++)if(data[(y*info.width+x)*4+3]>0){ink++;assert(x>0&&x<info.width-1&&y>0&&y<info.height-1,`${label}: ink must not touch boundary`);}
    assert(ink>0,`${label}: ink is rendered`);
    return c;
}
(async()=>{
    for(const [name,points] of [
        ['top',[[20,10],[100,0],[200,-20]]], ['bottom',[[20,80],[110,100],[200,120]]],
        ['left',[[10,20],[0,50],[-40,70]]], ['right',[[380,20],[400,50],[440,70]]],
        ['all edges',[[0,0],[400,100],[450,120],[-50,-20]]], ['dot on corner',[[0,0],[0,0]]]
    ]) await check(points,name);
    const small=await check([[1,40],[2,45]],'short edge stroke');
    assert(Math.abs(small.marks()[0].matrix[2]) < 30, 'A small edge stroke is not jumped to the center');
    assert.equal(small.marks()[0].matrix[3], 0, 'Unconstrained vertical position remains unchanged');
    const c=await check([[20,20],[150,30],[430,50]],'pointer outside right');
    assert(c.marks().some(m=>m.to && m.to[0]>800),'captured points outside the pad remain in the underlying stroke, not clamped');
    c.stroke([[150,60],[250,80]]); assert(c.marks().some(m=>m.to && m.to[0]>800),'earlier strokes remain after a second stroke');
    c.resize(300,160); assert(c.marks().length>0,'resize preserves ink');
    assert.equal(c.marks()[0].matrix[0],c.marks()[0].matrix[1]);
    c.pad.clear(); assert.equal(c.pad.hasInk,false); assert.equal(c.marks().length,0);
    const untouched=setup(false); untouched.stroke([[20,20],[40,40]]); assert.deepEqual(untouched.marks()[0].matrix,[1,1,0,0], 'other signature pads keep original behavior');
    console.log('PASS: signature ink fitted uniformly with full captured strokes, transparent edge margin, resizing and isolated opt-in.');
})().catch(err=>{console.error(err);process.exitCode=1});
