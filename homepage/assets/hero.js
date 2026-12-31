(function(){'use strict';
var h=document.querySelector('.hx');if(!h)return;
if(matchMedia('(prefers-reduced-motion:reduce)').matches||!matchMedia('(hover:hover)').matches)return;
var x=0,y=0,cx=0,cy=0,run=false;
function step(){cx+=(x-cx)*.08;cy+=(y-cy)*.08;h.style.setProperty('--mx',cx.toFixed(4));h.style.setProperty('--my',cy.toFixed(4));if(Math.abs(x-cx)+Math.abs(y-cy)>.002)requestAnimationFrame(step);else run=false}
function go(){if(!run){run=true;requestAnimationFrame(step)}}
h.addEventListener('pointermove',function(e){if(document.documentElement.classList.contains('mo-paused')){x=y=0;h.classList.remove('on');go();return}var r=h.getBoundingClientRect();x=(e.clientX-r.left)/r.width*2-1;y=(e.clientY-r.top)/r.height*2-1;h.classList.add('on');go()});
h.addEventListener('pointerleave',function(){x=y=0;h.classList.remove('on');go()});
})();
