<?php
/**
 * Animated rural Nepal hill-road SVG illustration:
 * Himalayan peaks, layered green hills, village houses, trees, curved road,
 * animated dashed route line, pulsing location markers, and moving local bus.
 */
?>
<div class="gg-scene-frame" aria-label="Animated illustration of a bus travelling along a curved hill road in Nepal">
    <svg class="gg-scene-svg" viewBox="0 0 1120 390" fill="none" xmlns="http://www.w3.org/2000/svg" role="img">
        <defs>
            <linearGradient id="ggSky" x1="0" y1="0" x2="0" y2="1">
                <stop offset="0%" stop-color="#e3f3fa"/>
                <stop offset="60%" stop-color="#edf7f2"/>
                <stop offset="100%" stop-color="#e1f2e6"/>
            </linearGradient>
            <linearGradient id="ggHill1" x1="0" y1="0" x2="0" y2="1">
                <stop offset="0%" stop-color="#8cc5a6"/>
                <stop offset="100%" stop-color="#5da882"/>
            </linearGradient>
            <linearGradient id="ggHill2" x1="0" y1="0" x2="0" y2="1">
                <stop offset="0%" stop-color="#4e9e77"/>
                <stop offset="100%" stop-color="#2e7d5b"/>
            </linearGradient>
            <linearGradient id="ggHill3" x1="0" y1="0" x2="0" y2="1">
                <stop offset="0%" stop-color="#2e7d5b"/>
                <stop offset="100%" stop-color="#1f5c42"/>
            </linearGradient>
            <path id="ggBusRoadPath" d="M 48 334 C 210 318, 290 238, 465 256 C 635 274, 725 186, 910 212 C 995 224, 1052 204, 1095 190"/>
        </defs>

        <!-- Sky -->
        <rect width="1120" height="390" fill="url(#ggSky)"/>

        <!-- Soft sunlit clouds -->
        <g fill="#ffffff" opacity=".72">
            <ellipse cx="215" cy="72" rx="68" ry="18"/>
            <ellipse cx="255" cy="64" rx="44" ry="15"/>
            <ellipse cx="830" cy="64" rx="76" ry="20"/>
            <ellipse cx="882" cy="56" rx="48" ry="15"/>
        </g>

        <!-- Subtle Himalayan mountain silhouettes -->
        <polygon points="90,235 260,82 430,235" fill="#c6e4f1"/>
        <polygon points="260,82 215,126 248,120 266,138 298,118 318,132" fill="#ffffff" opacity=".92"/>
        <polygon points="340,235 555,46 765,235" fill="#b4d9ec"/>
        <polygon points="555,46 496,102 536,96 562,120 604,92 632,110" fill="#ffffff" opacity=".95"/>
        <polygon points="650,235 875,68 1090,235" fill="#c0e0ef"/>
        <polygon points="875,68 824,114 860,108 884,128 922,106 944,120" fill="#ffffff" opacity=".92"/>

        <!-- Layered green hills -->
        <path d="M0 245 Q190 150 410 210 T840 175 T1120 198 L1120 390 L0 390 Z" fill="url(#ggHill1)"/>
        <path d="M0 285 Q240 195 500 248 T960 205 L1120 225 L1120 390 L0 390 Z" fill="url(#ggHill2)"/>
        <path d="M0 328 Q310 250 610 296 T1120 255 L1120 390 L0 390 Z" fill="url(#ggHill3)"/>

        <!-- Rural Nepali village houses -->
        <g transform="translate(278,194)">
            <rect x="0" y="13" width="32" height="20" rx="2" fill="#ffffff"/>
            <polygon points="-4,13 16,0 36,13" fill="#c25934"/>
            <rect x="7" y="20" width="6" height="7" rx="1" fill="#2e7d5b"/>
            <rect x="19" y="20" width="6" height="13" rx="1" fill="#5c3d2e"/>
        </g>
        <g transform="translate(318,205)">
            <rect x="0" y="10" width="24" height="16" rx="2" fill="#f8fafc"/>
            <polygon points="-3,10 12,0 27,10" fill="#b45309"/>
            <rect x="9" y="16" width="6" height="10" rx="1" fill="#5c3d2e"/>
        </g>
        <g transform="translate(742,164)">
            <rect x="0" y="13" width="34" height="21" rx="2" fill="#ffffff"/>
            <polygon points="-4,13 17,0 38,13" fill="#c25934"/>
            <rect x="7" y="20" width="6" height="7" rx="1" fill="#2e7d5b"/>
            <rect x="21" y="20" width="6" height="7" rx="1" fill="#2e7d5b"/>
        </g>

        <!-- Pine & hillside trees -->
        <g fill="#1d5f43">
            <polygon points="155,260 169,224 183,260"/>
            <polygon points="178,266 190,236 202,266"/>
            <polygon points="415,244 428,210 441,244"/>
            <polygon points="622,250 635,214 648,250"/>
            <polygon points="644,256 655,226 666,256"/>
            <polygon points="942,202 955,168 968,202"/>
            <polygon points="966,208 977,178 988,208"/>
        </g>

        <!-- Curved hill road surface -->
        <use href="#ggBusRoadPath" stroke="#1e2f27" stroke-width="28" stroke-linecap="round" fill="none" opacity=".18" transform="translate(0,4)"/>
        <use href="#ggBusRoadPath" stroke="#33453d" stroke-width="24" stroke-linecap="round" fill="none"/>
        <use href="#ggBusRoadPath" stroke="#b5d98c" stroke-width="2.5" stroke-linecap="round" fill="none" class="gg-route-dash"/>

        <!-- Location markers with subtle pulse -->
        <!-- Start marker -->
        <g transform="translate(152,306)">
            <circle cx="0" cy="0" r="12" fill="#2e7d5b" opacity=".28" class="gg-pulse-ring"/>
            <circle cx="0" cy="0" r="7" fill="#ffffff" stroke="#2e7d5b" stroke-width="3.5"/>
        </g>
        <!-- Mid-route village stop -->
        <g transform="translate(566,254)">
            <circle cx="0" cy="0" r="11" fill="#f59e0b" opacity=".32" class="gg-pulse-ring delay-1"/>
            <circle cx="0" cy="0" r="6.5" fill="#ffffff" stroke="#d97706" stroke-width="3"/>
        </g>
        <!-- Destination marker -->
        <g transform="translate(950,213)">
            <circle cx="0" cy="0" r="13" fill="#2e7d5b" opacity=".28" class="gg-pulse-ring delay-2"/>
            <circle cx="0" cy="0" r="7.5" fill="#2e7d5b" stroke="#ffffff" stroke-width="3"/>
        </g>

        <!-- Animated local passenger bus gliding along the curved road -->
        <g class="gg-bus-sprite">
            <animateMotion dur="14s" repeatCount="indefinite" rotate="auto" class="gg-svg-motion">
                <mpath href="#ggBusRoadPath"/>
            </animateMotion>
            <g transform="translate(-26,-24)">
                <!-- Bus drop shadow -->
                <ellipse cx="26" cy="24" rx="22" ry="4.5" fill="#0f172a" opacity=".28"/>
                <!-- Bus body -->
                <rect x="2" y="2" width="48" height="20" rx="5" fill="#f59e0b" stroke="#92400e" stroke-width="1.5"/>
                <!-- Roof strip -->
                <rect x="6" y="4" width="38" height="3" rx="1.5" fill="#fde68a" opacity=".8"/>
                <!-- Windows -->
                <rect x="7" y="8" width="8" height="7" rx="1.5" fill="#1e3a5f"/>
                <rect x="17" y="8" width="8" height="7" rx="1.5" fill="#1e3a5f"/>
                <rect x="27" y="8" width="8" height="7" rx="1.5" fill="#1e3a5f"/>
                <path d="M37 8 H46 C47.5 8 48.5 9 48.5 10.5 V15 H37 Z" fill="#1e3a5f"/>
                <!-- Stripe -->
                <rect x="3" y="17" width="46" height="2" fill="#2e7d5b"/>
                <!-- Headlight -->
                <circle cx="49" cy="18.5" r="1.5" fill="#fef9c3"/>
                <!-- Wheels -->
                <circle cx="13" cy="22" r="4.2" fill="#111827"/>
                <circle cx="13" cy="22" r="1.8" fill="#cbd5e1"/>
                <circle cx="39" cy="22" r="4.2" fill="#111827"/>
                <circle cx="39" cy="22" r="1.8" fill="#cbd5e1"/>
            </g>
        </g>
    </svg>
</div>
