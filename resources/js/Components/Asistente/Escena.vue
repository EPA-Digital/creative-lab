<script setup>
import { computed } from 'vue';
import { svgEscena } from '@/Components/Asistente/monstruos';

// Escena animada del Asistente (2026-12-04, diseño del equipo): un dibujo de
// 120×80 con los monstruos haciendo algo (antro, posada, altar…).
const props = defineProps({
    nombre: { type: String, required: true },
    ancho: { type: Number, default: 150 },
});

// SVG propio de escenas.js (nunca texto de usuarios): seguro para v-html.
const dibujo = computed(() => svgEscena(props.nombre));
</script>

<template>
    <span class="escena-asistente" :style="{ width: `${ancho}px` }" aria-hidden="true">
        <svg viewBox="0 0 120 80" :width="ancho" :height="Math.round((ancho * 2) / 3)" v-html="dibujo" />
    </span>
</template>

<!-- Sin scoped: las clases viven dentro del SVG que entra por v-html.
     Todo va debajo de .escena-asistente y las animaciones llevan prefijo esc-. -->
<style>
.escena-asistente {
    display: inline-block;
    flex: none;
    line-height: 0;
}
.escena-asistente svg {
    display: block;
    overflow: hidden;
    border-radius: 12px;
}
.escena-asistente .m{transform-box:fill-box;transform-origin:50% 100%}
.escena-asistente .baila{animation:esc-baila .5s ease-in-out infinite alternate}
@keyframes esc-baila{from{transform:rotate(-10deg)}to{transform:rotate(10deg) translateY(-4px)}}
.escena-asistente .cabeceo{animation:esc-cabeceo .4s ease-in-out infinite alternate}
@keyframes esc-cabeceo{to{transform:translateY(3px) rotate(4deg)}}
.escena-asistente .flota{animation:esc-flota 1.6s ease-in-out infinite}
@keyframes esc-flota{50%{transform:translateY(4px) rotate(5deg)}}
.escena-asistente .trota{animation:esc-trota .3s ease-in-out infinite alternate}
@keyframes esc-trota{to{transform:translateY(-4px) rotate(-4deg)}}
.escena-asistente .respira{animation:esc-respira 3s ease-in-out infinite}
@keyframes esc-respira{50%{transform:translateY(-4px) scale(1.03)}}
.escena-asistente .emocion{animation:esc-emocion 1.8s ease-in-out infinite}
@keyframes esc-emocion{0%,60%,100%{transform:none}70%{transform:translateY(-9px)}80%{transform:none}}
.escena-asistente .volante{animation:esc-volante 1s ease-in-out infinite alternate}
@keyframes esc-volante{from{transform:rotate(-6deg)}to{transform:rotate(6deg)}}
.escena-asistente .rebote{animation:esc-rebote .18s ease-in-out infinite alternate}
@keyframes esc-rebote{to{transform:translateY(2px)}}
.escena-asistente .gira{animation:esc-gira 1.2s linear infinite;transform-box:fill-box;transform-origin:center}
@keyframes esc-gira{to{transform:rotate(360deg)}}
.escena-asistente .gira-vol{animation:esc-gira-vol 1s ease-in-out infinite alternate;transform-box:fill-box;transform-origin:center}
@keyframes esc-gira-vol{from{transform:rotate(-25deg)}to{transform:rotate(25deg)}}
.escena-asistente .pierna{animation:esc-pierna .3s ease-in-out infinite alternate;transform-box:fill-box;transform-origin:50% 0}
.escena-asistente .pierna.b{animation-direction:alternate-reverse}
@keyframes esc-pierna{from{transform:rotate(-30deg)}to{transform:rotate(30deg)}}
.escena-asistente .brazo{animation:esc-brazo .8s ease-in-out infinite alternate;transform-box:fill-box;transform-origin:100% 100%}
.escena-asistente .brazo.b{transform-origin:0 100%;animation-direction:alternate-reverse}
@keyframes esc-brazo{from{transform:rotate(-35deg)}to{transform:rotate(25deg)}}
.escena-asistente .perreo{animation:esc-perreo .16s ease-in-out infinite alternate;transform-box:fill-box;transform-origin:50% 0}
@keyframes esc-perreo{from{transform:rotate(-12deg) translateX(-2px)}to{transform:rotate(12deg) translateX(2px)}}
.escena-asistente .luz{animation:esc-luz 1.2s ease-in-out infinite alternate}
@keyframes esc-luz{from{opacity:.08}to{opacity:.45}}
.escena-asistente .nota{animation:esc-nota 2s linear infinite}
@keyframes esc-nota{0%{transform:translateY(6px);opacity:0}50%{opacity:1}100%{transform:translateY(-10px);opacity:0}}
.escena-asistente .suelo{animation:esc-suelo .5s linear infinite}
@keyframes esc-suelo{to{stroke-dashoffset:-14}}
.escena-asistente .olas{animation:esc-olas 1.5s linear infinite}
@keyframes esc-olas{to{transform:translateX(-20px)}}
.escena-asistente .burbuja{animation:esc-burbuja 2s ease-in infinite}
@keyframes esc-burbuja{0%{transform:translateY(0);opacity:.9}100%{transform:translateY(-18px);opacity:0}}
.escena-asistente .vel{animation:esc-vel .6s linear infinite}
@keyframes esc-vel{0%{transform:translateX(8px);opacity:0}50%{opacity:1}100%{transform:translateX(-10px);opacity:0}}
.escena-asistente .auto{animation:esc-auto 3s linear infinite}
@keyframes esc-auto{from{transform:translateX(-12px)}to{transform:translateX(66px)}}
.escena-asistente .sirena{animation:esc-sirena .3s steps(1) infinite}
@keyframes esc-sirena{50%{fill:#3f63ff}}
.escena-asistente .zoom{animation:esc-zoom 1.3s linear infinite}
@keyframes esc-zoom{from{transform:translateX(-16px)}to{transform:translateX(80px)}}
.escena-asistente .control{animation:esc-control .2s steps(2) infinite}
@keyframes esc-control{50%{transform:translate(1px,-1px)}}
.escena-asistente .panza{animation:esc-panza 2.6s ease-in-out infinite;transform-box:fill-box;transform-origin:50% 0}
@keyframes esc-panza{50%{transform:scale(1.08,1.12)}}
.escena-asistente .suenio{animation:esc-suenio 2.6s ease-in-out infinite;transform-box:fill-box;transform-origin:0 50%}
@keyframes esc-suenio{0%{transform:scale(.2)}80%{transform:scale(1.2);opacity:.8}90%,100%{transform:scale(1.4);opacity:0}}
.escena-asistente .strobe{animation:esc-strobe .5s steps(1) infinite}
@keyframes esc-strobe{50%{opacity:.12}}
.escena-asistente .laser{animation:esc-laser 1.6s ease-in-out infinite alternate;transform-box:view-box}
@keyframes esc-laser{from{transform:rotate(-12deg)}to{transform:rotate(12deg)}}
.escena-asistente .tuki{animation:esc-tuki .22s ease-in-out infinite alternate}
@keyframes esc-tuki{to{transform:translateY(-5px) rotate(4deg)}}
.escena-asistente .canta{animation:esc-canta .6s ease-in-out infinite alternate}
@keyframes esc-canta{to{transform:rotate(6deg) scale(1.04)}}
.escena-asistente .balanceo{animation:esc-balanceo 1.4s ease-in-out infinite alternate}
@keyframes esc-balanceo{from{transform:rotate(-8deg)}to{transform:rotate(8deg)}}
.escena-asistente .llama{animation:esc-llama .25s ease-in-out infinite alternate;transform-box:fill-box;transform-origin:50% 100%}
@keyframes esc-llama{to{transform:scale(.8,1.2)}}
.escena-asistente .sweep{animation:esc-sweep 2.4s linear infinite}
@keyframes esc-sweep{from{width:0}to{width:60px}}
.escena-asistente .mecer{animation:esc-mecer 2s ease-in-out infinite alternate;transform-box:fill-box;transform-origin:50% 100%}
@keyframes esc-mecer{from{transform:rotate(-14deg)}to{transform:rotate(-20deg)}}
.escena-asistente .chicle{animation:esc-chicle 2.2s ease-in infinite;transform-box:fill-box;transform-origin:0 50%}
@keyframes esc-chicle{0%{transform:scale(.1)}85%{transform:scale(1.3)}86%,100%{transform:scale(0)}}
.escena-asistente .avion{animation:esc-avion 4s linear infinite}
@keyframes esc-avion{0%{transform:translate(-20px,10px) rotate(-8deg)}100%{transform:translate(140px,-8px) rotate(6deg)}}
.escena-asistente .teclea{animation:esc-teclea-m .12s steps(2) infinite}
@keyframes esc-teclea-m{50%{transform:translateY(1px)}}
.escena-asistente .nieve{animation:esc-nieve 3s linear infinite}
@keyframes esc-nieve{from{transform:translateY(-10px)}to{transform:translateY(85px)}}
.escena-asistente .foco{animation:esc-foco .8s steps(1) infinite}
@keyframes esc-foco{50%{opacity:.25}}
.escena-asistente .sube{animation:esc-sube 3s ease-in infinite}
@keyframes esc-sube{0%{transform:translateY(10px);opacity:0}30%{opacity:1}100%{transform:translateY(-50px);opacity:0}}
.escena-asistente .latido{animation:esc-latido .8s ease-in-out infinite;transform-box:fill-box;transform-origin:center}
@keyframes esc-latido{30%{transform:scale(1.25)}}
.escena-asistente .fuego{animation:esc-fuego 1.8s ease-out infinite;transform-box:fill-box;transform-origin:center}
@keyframes esc-fuego{0%{transform:scale(.1);opacity:1}70%{opacity:1}100%{transform:scale(1.2);opacity:0}}
.escena-asistente .picado{animation:esc-picado 1.6s ease-in-out infinite alternate;transform-box:fill-box;transform-origin:50% 0}
@keyframes esc-picado{from{transform:rotate(-5deg)}to{transform:rotate(5deg)}}
.escena-asistente .scrollv{animation:esc-scrollv 3.6s ease-in-out infinite}
@keyframes esc-scrollv{0%,28%{transform:translateY(0)}36%,61%{transform:translateY(-26px)}69%,94%{transform:translateY(-52px)}100%{transform:translateY(-78px)}}
.escena-asistente .ch-izq{animation:esc-ch-izq 2s ease-in-out infinite alternate}
@keyframes esc-ch-izq{to{transform:rotate(9deg)}}
.escena-asistente .ch-der{animation:esc-ch-der 2s ease-in-out infinite alternate}
@keyframes esc-ch-der{to{transform:rotate(-9deg)}}
.escena-asistente .espia{animation:esc-espia 3s ease-in-out infinite}
@keyframes esc-espia{0%,20%,90%,100%{transform:translateX(12px)}35%,75%{transform:translateX(0)}}
.escena-asistente .ondea{animation:esc-ondea 1.2s ease-in-out infinite alternate;transform-box:fill-box;transform-origin:0 50%}
@keyframes esc-ondea{from{transform:skewY(-5deg)}to{transform:skewY(5deg)}}
.escena-asistente .murc{animation:esc-murc .5s ease-in-out infinite alternate}
@keyframes esc-murc{to{transform:translate(6px,-4px) scaleY(.6)}}
.escena-asistente .fase1{animation:esc-fase1 6s steps(1) infinite}
@keyframes esc-fase1{0%{opacity:1}50%{opacity:0}}
.escena-asistente .fase2{animation:esc-fase2 6s steps(1) infinite}
@keyframes esc-fase2{0%{opacity:0}50%{opacity:1}}
.escena-asistente .vapor{animation:esc-vapor 2s ease-in-out infinite}
.escena-asistente .vapor+.vapor{animation-delay:.7s}
@keyframes esc-vapor{0%{opacity:0;transform:translateY(0)}50%{opacity:.9}100%{opacity:0;transform:translateY(-6px)}}
.escena-asistente .zz{animation:esc-zz 2.4s ease-in-out infinite}
.escena-asistente .zz+.zz{animation-delay:1.2s}
@keyframes esc-zz{0%{opacity:0;transform:translate(0,0)}50%{opacity:1}100%{opacity:0;transform:translate(4px,-8px)}}
.escena-asistente .conf{animation:esc-confeti 1.2s ease-in-out infinite alternate;transform-box:fill-box;transform-origin:center}
@keyframes esc-confeti{0%{transform:translateY(-4px) rotate(0)}100%{transform:translateY(6px) rotate(180deg)}}
@media (prefers-reduced-motion: reduce) {
    .escena-asistente svg,
    .escena-asistente svg * {
        animation: none !important;
    }
}
</style>
