/**
 * Gantabya Photorealistic 3D Nepali Deluxe Coach Bus Hero Background
 * - Real Gantabya logo livery on bus sides, front emblem & rear
 * - Translucent tinted panoramic glass revealing real interior passenger seats & warm cabin lighting
 * - Wheel arches, luggage bay doors, entry door, Nepali license plates, projector LED headlights,
 *   roof AC unit, marker lights, multi-spoke alloy wheels with lug nuts & brake rotors
 * - Clean realistic Nepal valley highway with metallic guardrails, sky gradient dome,
 *   snow-capped Himalayan range & smooth rolling green hills
 * - Smooth continuous 360° camera orbit + drag-to-orbit + mouse parallax + polite click horn
 */
(async function initGantabyaHero3D() {
    const container = document.getElementById('ggHeroBus3D');
    const heroEl = container ? container.closest('.gg-hero') : null;
    if (!container || !heroEl) return;

    if (window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
        return;
    }

    const testCanvas = document.createElement('canvas');
    const gl = testCanvas.getContext('webgl2') || testCanvas.getContext('webgl');
    if (!gl) return;

    let THREE;
    try {
        THREE = await import('https://cdn.jsdelivr.net/npm/three@0.160.0/build/three.module.js');
    } catch (_) {
        try {
            THREE = await import('https://unpkg.com/three@0.160.0/build/three.module.js');
        } catch (__) {
            return;
        }
    }

    const logoUrl = container.getAttribute('data-logo-url') || '';
    const width0 = heroEl.clientWidth || window.innerWidth;
    const isMobile = width0 < 640;
    const isTablet = width0 >= 640 && width0 < 1024;
    const maxDpr = isMobile ? 1.15 : (isTablet ? 1.5 : 2.0);

    // ------------------------------------------------------------------
    // 1. Renderer, Scene, Sky Dome & Automotive Reflection Environment
    // ------------------------------------------------------------------
    const renderer = new THREE.WebGLRenderer({
        antialias: true,
        alpha: true,
        powerPreference: 'high-performance',
    });
    renderer.setPixelRatio(Math.min(window.devicePixelRatio || 1, maxDpr));
    renderer.setSize(heroEl.clientWidth, heroEl.clientHeight);
    renderer.outputColorSpace = THREE.SRGBColorSpace;
    renderer.toneMapping = THREE.ACESFilmicToneMapping;
    renderer.toneMappingExposure = 1.08;
    renderer.shadowMap.enabled = !isMobile;
    renderer.shadowMap.type = THREE.PCFSoftShadowMap;
    renderer.domElement.style.width = '100%';
    renderer.domElement.style.height = '100%';
    renderer.domElement.style.display = 'block';
    container.appendChild(renderer.domElement);

    const scene = new THREE.Scene();
    scene.fog = new THREE.FogExp2(0xedf5f1, 0.0118);

    // Procedural Sky Gradient Texture (soft Himalayan daylight blue -> warm mist horizon)
    function makeSkyTexture() {
        const c = document.createElement('canvas');
        c.width = 32;
        c.height = 512;
        const ctx = c.getContext('2d');
        const g = ctx.createLinearGradient(0, 0, 0, 512);
        g.addColorStop(0.00, '#8cc4e4');
        g.addColorStop(0.32, '#c5e2f2');
        g.addColorStop(0.52, '#eaf5f1');
        g.addColorStop(0.62, '#eef6f0');
        g.addColorStop(1.00, '#dcece1');
        ctx.fillStyle = g;
        ctx.fillRect(0, 0, 32, 512);
        const tex = new THREE.CanvasTexture(c);
        tex.colorSpace = THREE.SRGBColorSpace;
        return tex;
    }

    const skyTex = makeSkyTexture();
    function makeNightSkyTexture() {
        const c = document.createElement('canvas');
        c.width = 32;
        c.height = 512;
        const ctx = c.getContext('2d');
        const g = ctx.createLinearGradient(0, 0, 0, 512);
        g.addColorStop(0.00, '#030814');
        g.addColorStop(0.35, '#0a182c');
        g.addColorStop(0.55, '#12263a');
        g.addColorStop(0.75, '#0b1822');
        g.addColorStop(1.00, '#071118');
        ctx.fillStyle = g;
        ctx.fillRect(0, 0, 32, 512);
        const tex = new THREE.CanvasTexture(c);
        tex.colorSpace = THREE.SRGBColorSpace;
        return tex;
    }
    const nightSkyTex = makeNightSkyTexture();
    const skyMat = new THREE.MeshBasicMaterial({ map: skyTex, side: THREE.BackSide, fog: false });
    const skyDome = new THREE.Mesh(new THREE.SphereGeometry(120, 32, 20), skyMat);
    scene.add(skyDome);

    // Night-only 3D Starfield & Glowing Moon
    const nightExtras = new THREE.Group();
    const starCount = isMobile ? 160 : 340;
    const starPositions = new Float32Array(starCount * 3);
    for (let i = 0; i < starCount; i++) {
        const theta = Math.random() * Math.PI * 2;
        const phi = Math.random() * Math.PI * 0.42;
        const r = 104;
        starPositions[i * 3]     = r * Math.sin(phi) * Math.cos(theta);
        starPositions[i * 3 + 1] = r * Math.cos(phi) + 4;
        starPositions[i * 3 + 2] = r * Math.sin(phi) * Math.sin(theta);
    }
    const starGeo = new THREE.BufferGeometry();
    starGeo.setAttribute('position', new THREE.BufferAttribute(starPositions, 3));
    const starMat = new THREE.PointsMaterial({ color: 0xf1f5ff, size: 0.75, transparent: true, opacity: 0, fog: false });
    nightExtras.add(new THREE.Points(starGeo, starMat));

    const moonMat = new THREE.MeshBasicMaterial({ color: 0xfef9c3, transparent: true, opacity: 0, fog: false });
    const moon = new THREE.Mesh(new THREE.SphereGeometry(3.2, 20, 16), moonMat);
    moon.position.set(-34, 42, -78);
    nightExtras.add(moon);
    scene.add(nightExtras);

    // Studio-Daylight PMREM Environment Map for realistic clearcoat & glass reflections
    let dayEnvTexture = null;
    (function buildAutomotiveEnvMap() {
        const pmrem = new THREE.PMREMGenerator(renderer);
        const envScene = new THREE.Scene();
        envScene.background = new THREE.Color(0xdceef6);

        const dome = new THREE.Mesh(
            new THREE.SphereGeometry(24, 24, 16),
            new THREE.MeshBasicMaterial({ map: skyTex, side: THREE.BackSide })
        );
        envScene.add(dome);

        // Bright sun & soft skybox reflection cards for sharp metallic specular highlights
        const sunCard = new THREE.Mesh(new THREE.PlaneGeometry(10, 10), new THREE.MeshBasicMaterial({ color: 0xfffdf5 }));
        sunCard.position.set(12, 14, 10);
        sunCard.lookAt(0, 0, 0);
        envScene.add(sunCard);

        const strip1 = new THREE.Mesh(new THREE.PlaneGeometry(24, 3.5), new THREE.MeshBasicMaterial({ color: 0xffffff }));
        strip1.position.set(0, 12, 0);
        strip1.rotation.x = Math.PI / 2;
        envScene.add(strip1);

        const envRT = pmrem.fromScene(envScene, 0.03);
        dayEnvTexture = envRT.texture;
        scene.environment = dayEnvTexture;
        pmrem.dispose();
    })();

    const camera = new THREE.PerspectiveCamera(
        isMobile ? 44 : 33,
        heroEl.clientWidth / Math.max(1, heroEl.clientHeight),
        0.2,
        220
    );

    // Natural golden-daylight Nepal sun + sky hemisphere + cool bounce fill
    const hemiLight = new THREE.HemisphereLight(0xdff1fc, 0x7ea888, 0.95);
    scene.add(hemiLight);

    const sunLight = new THREE.DirectionalLight(0xfff9ec, 1.85);
    sunLight.position.set(16, 24, 14);
    if (!isMobile) {
        sunLight.castShadow = true;
        sunLight.shadow.mapSize.set(isTablet ? 1024 : 2048, isTablet ? 1024 : 2048);
        sunLight.shadow.camera.near = 2;
        sunLight.shadow.camera.far = 65;
        const sd = 13;
        sunLight.shadow.camera.left = -sd;
        sunLight.shadow.camera.right = sd;
        sunLight.shadow.camera.top = sd;
        sunLight.shadow.camera.bottom = -sd;
        sunLight.shadow.bias = -0.0004;
        sunLight.shadow.radius = 2.5;
    }
    scene.add(sunLight);

    const rimLight = new THREE.DirectionalLight(0xbde3f7, 0.7);
    rimLight.position.set(-18, 9, -14);
    scene.add(rimLight);

    // ------------------------------------------------------------------
    // 2. Clean Realistic Nepal Highway & Snow-Capped Himalayan Valley
    // ------------------------------------------------------------------
    const envGroup = new THREE.Group();
    scene.add(envGroup);

    // Procedural subtle meadow grass ground texture
    function makeGrassTexture() {
        const c = document.createElement('canvas');
        c.width = 256;
        c.height = 256;
        const ctx = c.getContext('2d');
        ctx.fillStyle = '#c8dfc9';
        ctx.fillRect(0, 0, 256, 256);
        for (let i = 0; i < 1800; i++) {
            ctx.fillStyle = i % 2 === 0 ? 'rgba(82,135,96,0.09)' : 'rgba(235,247,236,0.12)';
            ctx.fillRect(Math.random() * 256, Math.random() * 256, 3, 2);
        }
        const tex = new THREE.CanvasTexture(c);
        tex.wrapS = THREE.RepeatWrapping;
        tex.wrapT = THREE.RepeatWrapping;
        tex.repeat.set(28, 28);
        tex.colorSpace = THREE.SRGBColorSpace;
        return tex;
    }

    const groundTex = makeGrassTexture();
    const ground = new THREE.Mesh(
        new THREE.CircleGeometry(105, 64),
        new THREE.MeshStandardMaterial({ map: groundTex, roughness: 0.96, metalness: 0.0 })
    );
    ground.rotation.x = -Math.PI / 2;
    ground.position.y = -0.03;
    ground.receiveShadow = true;
    envGroup.add(ground);

    // Realistic 360° Snow-Capped Himalayan Mountain Range + Rolling Green Foothills
    function buildMountainRing(radius, baseH, ampH, freq, lowColor, highColor, snowLine) {
        const segs = 160;
        const geo = new THREE.CylinderGeometry(radius, radius, 1, segs, 6, true);
        const pos = geo.attributes.position;
        const cols = new Float32Array(pos.count * 3);
        const cLow = new THREE.Color(lowColor);
        const cHigh = new THREE.Color(highColor);
        const cSnow = new THREE.Color(0xf8fcff);
        const tmp = new THREE.Color();

        for (let i = 0; i < pos.count; i++) {
            const rawY = pos.getY(i); // -0.5 to +0.5
            const frac = rawY + 0.5;  // 0 at base, 1 at crest
            const angle = Math.atan2(pos.getZ(i), pos.getX(i));
            const ridge =
                baseH +
                Math.sin(angle * freq + 0.4) * ampH +
                Math.sin(angle * (freq * 2.2) + 1.9) * (ampH * 0.48) +
                Math.cos(angle * (freq * 4.1) - 0.7) * (ampH * 0.22);
            const y = Math.max(-0.5, frac * Math.max(2.0, ridge) - 0.4);
            pos.setY(i, y);

            if (snowLine && frac > snowLine) {
                const st = THREE.MathUtils.clamp((frac - snowLine) / (1 - snowLine), 0, 1);
                tmp.copy(cHigh).lerp(cSnow, Math.pow(st, 0.75));
            } else {
                tmp.copy(cLow).lerp(cHigh, frac);
            }
            cols[i * 3] = tmp.r;
            cols[i * 3 + 1] = tmp.g;
            cols[i * 3 + 2] = tmp.b;
        }
        geo.setAttribute('color', new THREE.BufferAttribute(cols, 3));
        geo.computeVertexNormals();
        return new THREE.Mesh(
            geo,
            new THREE.MeshStandardMaterial({
                vertexColors: true,
                roughness: 0.95,
                metalness: 0.0,
                side: THREE.BackSide,
            })
        );
    }

    // Far snow-capped Himalayas (360° panoramic horizon)
    envGroup.add(buildMountainRing(84, 15.5, 7.5, 5, 0x8eaec4, 0x6f93ad, 0.58));
    // Mid lush green Nepali foothills
    envGroup.add(buildMountainRing(56, 6.2, 3.2, 6, 0x8ab896, 0x5c9472, null));

    // Realistic Textured Asphalt Highway with Tire Tracks, Curb & Metallic Guardrails
    const roadCanvas = document.createElement('canvas');
    roadCanvas.width = 512;
    roadCanvas.height = 512;
    const rctx = roadCanvas.getContext('2d');
    const rg = rctx.createLinearGradient(0, 0, 512, 0);
    rg.addColorStop(0.00, '#7c878d');
    rg.addColorStop(0.05, '#3b444c');
    rg.addColorStop(0.26, '#323a41'); // subtle tire wear track
    rg.addColorStop(0.50, '#3a434b');
    rg.addColorStop(0.74, '#323a41'); // subtle tire wear track
    rg.addColorStop(0.95, '#3b444c');
    rg.addColorStop(1.00, '#7c878d');
    rctx.fillStyle = rg;
    rctx.fillRect(0, 0, 512, 512);
    // Fine asphalt mineral grain
    for (let i = 0; i < 2400; i++) {
        rctx.fillStyle = i % 2 === 0 ? 'rgba(255,255,255,0.032)' : 'rgba(0,0,0,0.045)';
        rctx.fillRect(Math.random() * 512, Math.random() * 512, 2, 2);
    }
    // Crisp white shoulder lines
    rctx.fillStyle = 'rgba(248, 250, 252, 0.82)';
    rctx.fillRect(32, 0, 10, 512);
    rctx.fillRect(470, 0, 10, 512);
    // Center dashed lane divider
    rctx.fillStyle = 'rgba(254, 240, 138, 0.88)';
    for (let y = 20; y < 512; y += 128) {
        rctx.fillRect(250, y, 12, 62);
    }

    const roadTex = new THREE.CanvasTexture(roadCanvas);
    roadTex.wrapS = THREE.RepeatWrapping;
    roadTex.wrapT = THREE.RepeatWrapping;
    roadTex.repeat.set(1, 24);
    roadTex.colorSpace = THREE.SRGBColorSpace;
    roadTex.anisotropy = 8;

    const roadMesh = new THREE.Mesh(
        new THREE.PlaneGeometry(6.4, 150),
        new THREE.MeshStandardMaterial({ map: roadTex, roughness: 0.82, metalness: 0.05 })
    );
    roadMesh.rotation.x = -Math.PI / 2;
    roadMesh.position.y = 0.005;
    roadMesh.receiveShadow = true;
    envGroup.add(roadMesh);

    // Concrete road shoulders + sleek galvanized highway guardrails streaming smoothly
    const railMat = new THREE.MeshStandardMaterial({ color: 0xcbd5df, roughness: 0.35, metalness: 0.72 });
    const postMat = new THREE.MeshStandardMaterial({ color: 0x64748b, roughness: 0.55, metalness: 0.5 });
    const refMat  = new THREE.MeshStandardMaterial({ color: 0xf59e0b, emissive: 0xd97706, emissiveIntensity: 0.45 });

    [-3.55, 3.55].forEach((gx) => {
        const beam = new THREE.Mesh(new THREE.BoxGeometry(0.08, 0.24, 140), railMat);
        beam.position.set(gx, 0.56, 0);
        beam.castShadow = !isMobile;
        envGroup.add(beam);
    });

    const streamingPosts = [];
    const postGeo = new THREE.BoxGeometry(0.10, 0.72, 0.08);
    const refGeo  = new THREE.BoxGeometry(0.11, 0.09, 0.04);
    const postCount = isMobile ? 14 : 24;
    const postSpan = 120;
    for (let i = 0; i < postCount; i++) {
        const z = -postSpan / 2 + (i / postCount) * postSpan;
        [-3.62, 3.62].forEach((gx) => {
            const p = new THREE.Mesh(postGeo, postMat);
            p.position.set(gx, 0.36, z);
            const r = new THREE.Mesh(refGeo, refMat);
            r.position.set(gx > 0 ? -0.04 : 0.04, 0.20, 0);
            p.add(r);
            envGroup.add(p);
            streamingPosts.push(p);
        });
    }

    // Realistic Streaming Nepali Village Houses & Lush Roadside Jungles
    const streamingScenery = [];
    const scenerySpan = 130;

    const barkMat   = new THREE.MeshStandardMaterial({ color: 0x5c4230, roughness: 0.94 });
    const leafMats  = [
        new THREE.MeshStandardMaterial({ color: 0x1f5e3e, roughness: 0.86 }),
        new THREE.MeshStandardMaterial({ color: 0x2b754e, roughness: 0.85 }),
        new THREE.MeshStandardMaterial({ color: 0x3b865a, roughness: 0.88 }),
        new THREE.MeshStandardMaterial({ color: 0x1b4d36, roughness: 0.88 }),
    ];
    const rockMat   = new THREE.MeshStandardMaterial({ color: 0x7c8680, roughness: 0.94 });
    const wallCream = new THREE.MeshStandardMaterial({ color: 0xf4eee2, roughness: 0.88 });
    const wallOchre = new THREE.MeshStandardMaterial({ color: 0xb57952, roughness: 0.92 });
    const woodDark  = new THREE.MeshStandardMaterial({ color: 0x4a3325, roughness: 0.85 });
    const winGlow   = new THREE.MeshStandardMaterial({ color: 0x334740, emissive: 0xffe4a0, emissiveIntensity: 0.28, roughness: 0.3 });
    const roofColors = [0xa84b36, 0x3f6478, 0x7e4c3a, 0x2f6853];

    function createBroadleafTree(scale, matIdx) {
        const t = new THREE.Group();
        const trunk = new THREE.Mesh(new THREE.CylinderGeometry(0.14, 0.24, 2.2, 8), barkMat);
        trunk.position.y = 1.1;
        trunk.castShadow = !isMobile;
        t.add(trunk);

        const m1 = leafMats[matIdx % leafMats.length];
        const m2 = leafMats[(matIdx + 1) % leafMats.length];
        [
            [ 0.00, 2.85,  0.00, 1.35, m1],
            [-0.75, 2.45,  0.40, 0.95, m2],
            [ 0.78, 2.50, -0.35, 0.98, m1],
            [ 0.15, 3.55,  0.15, 0.92, m2],
            [-0.35, 2.65, -0.70, 0.88, m1],
        ].forEach(([cx, cy, cz, cr, cm]) => {
            const puff = new THREE.Mesh(new THREE.IcosahedronGeometry(cr, 1), cm);
            puff.position.set(cx, cy, cz);
            puff.scale.set(1.12, 0.88, 1.08);
            puff.castShadow = !isMobile;
            t.add(puff);
        });
        t.scale.setScalar(scale);
        return t;
    }

    function createHimalayanPine(scale, matIdx) {
        const t = new THREE.Group();
        const trunk = new THREE.Mesh(new THREE.CylinderGeometry(0.10, 0.18, 2.4, 7), barkMat);
        trunk.position.y = 1.2;
        trunk.castShadow = !isMobile;
        t.add(trunk);

        const mat = leafMats[matIdx % leafMats.length];
        [
            [1.65, 1.45, 1.65],
            [2.45, 1.20, 1.50],
            [3.20, 0.92, 1.35],
            [3.85, 0.62, 1.15],
        ].forEach(([py, r, h]) => {
            const tier = new THREE.Mesh(new THREE.ConeGeometry(r, h, 8), mat);
            tier.position.y = py;
            tier.castShadow = !isMobile;
            t.add(tier);
        });
        t.scale.setScalar(scale);
        return t;
    }

    function createBush(scale, matIdx) {
        const b = new THREE.Group();
        const m = leafMats[matIdx % leafMats.length];
        [[-0.45, 0.35, 0, 0.55], [0.1, 0.48, 0.15, 0.68], [0.55, 0.32, -0.1, 0.50]].forEach(([bx, by, bz, br]) => {
            const s = new THREE.Mesh(new THREE.IcosahedronGeometry(br, 1), m);
            s.position.set(bx, by, bz);
            s.scale.set(1.2, 0.78, 1.1);
            b.add(s);
        });
        b.scale.setScalar(scale);
        return b;
    }

    function createNepaliHouse(scale, roofHex) {
        const h = new THREE.Group();
        const roofMat = new THREE.MeshStandardMaterial({ color: roofHex, roughness: 0.72, metalness: 0.12 });

        // Stone/mud ochre lower floor
        const plinth = new THREE.Mesh(new THREE.BoxGeometry(3.6, 1.15, 2.7), wallOchre);
        plinth.position.y = 0.575;
        plinth.castShadow = !isMobile;
        plinth.receiveShadow = true;
        h.add(plinth);

        // Whitewashed upper story
        const upper = new THREE.Mesh(new THREE.BoxGeometry(3.52, 1.55, 2.62), wallCream);
        upper.position.y = 1.92;
        upper.castShadow = !isMobile;
        upper.receiveShadow = true;
        h.add(upper);

        // Wooden veranda deck & posts on front
        const deck = new THREE.Mesh(new THREE.BoxGeometry(3.7, 0.12, 0.75), woodDark);
        deck.position.set(0, 1.16, 1.62);
        h.add(deck);
        [-1.65, -0.55, 0.55, 1.65].forEach((px) => {
            const post = new THREE.Mesh(new THREE.BoxGeometry(0.09, 1.16, 0.09), woodDark);
            post.position.set(px, 0.58, 1.92);
            h.add(post);
        });

        // Realistic pitched gabled roof with overhanging eaves
        const roofShape = new THREE.Shape();
        roofShape.moveTo(-2.15, 0);
        roofShape.lineTo(2.15, 0);
        roofShape.lineTo(0, 1.38);
        roofShape.closePath();
        const roofGeo = new THREE.ExtrudeGeometry(roofShape, { depth: 3.35, bevelEnabled: false });
        roofGeo.translate(0, 0, -1.675);
        const roof = new THREE.Mesh(roofGeo, roofMat);
        roof.position.y = 2.66;
        roof.castShadow = !isMobile;
        h.add(roof);

        // Wooden door + framed windows on front & sides
        const door = new THREE.Mesh(new THREE.BoxGeometry(0.68, 1.02, 0.08), woodDark);
        door.position.set(0, 0.52, 1.35);
        h.add(door);

        [-1.05, 0, 1.05].forEach((wx) => {
            const frame = new THREE.Mesh(new THREE.BoxGeometry(0.56, 0.62, 0.09), woodDark);
            frame.position.set(wx, 1.95, 1.32);
            h.add(frame);
            const pane = new THREE.Mesh(new THREE.BoxGeometry(0.44, 0.50, 0.11), winGlow);
            pane.position.set(wx, 1.95, 1.32);
            h.add(pane);
        });

        h.scale.setScalar(scale);
        return h;
    }

    // Deterministic seeded layout for balanced village clusters & lush jungle along both sides
    let sSeed = 1337;
    function sRand() {
        sSeed = (sSeed * 16807) % 2147483647;
        return (sSeed - 1) / 2147483646;
    }

    // Place Nepali village houses along left & right hillsides
    const houseCount = isMobile ? 6 : 12;
    for (let i = 0; i < houseCount; i++) {
        const side = (i % 2 === 0) ? -1 : 1;
        const hx = side * (11.5 + sRand() * 14);
        const hz = -scenerySpan / 2 + (i / houseCount) * scenerySpan + (sRand() - 0.5) * 6;
        const house = createNepaliHouse(0.85 + sRand() * 0.35, roofColors[i % roofColors.length]);
        house.position.set(hx, 0, hz);
        // Face generally toward the highway
        house.rotation.y = (side > 0 ? -Math.PI / 2 : Math.PI / 2) + (sRand() - 0.5) * 0.45;
        envGroup.add(house);
        streamingScenery.push(house);
    }

    // Place dense lush jungle trees (mix of broadleaf & Himalayan pines)
    const treeCount = isMobile ? 34 : (isTablet ? 64 : 92);
    for (let i = 0; i < treeCount; i++) {
        const side = (i % 2 === 0) ? -1 : 1;
        const tx = side * (6.2 + sRand() * 26);
        const tz = -scenerySpan / 2 + sRand() * scenerySpan;
        const sc = 0.8 + sRand() * 0.85;
        const tree = (i % 3 === 0) ? createHimalayanPine(sc, i) : createBroadleafTree(sc, i);
        tree.position.set(tx, 0, tz);
        tree.rotation.y = sRand() * Math.PI * 2;
        envGroup.add(tree);
        streamingScenery.push(tree);
    }

    // Place roadside jungle bushes & mossy boulders along the grass shoulder
    const bushCount = isMobile ? 20 : 42;
    for (let i = 0; i < bushCount; i++) {
        const side = (i % 2 === 0) ? -1 : 1;
        const bx = side * (4.6 + sRand() * 6.5);
        const bz = -scenerySpan / 2 + sRand() * scenerySpan;
        const bush = createBush(0.75 + sRand() * 0.75, i);
        bush.position.set(bx, 0, bz);
        bush.rotation.y = sRand() * Math.PI * 2;
        envGroup.add(bush);
        streamingScenery.push(bush);

        if (i % 4 === 0) {
            const rock = new THREE.Mesh(new THREE.DodecahedronGeometry(0.45 + sRand() * 0.35, 0), rockMat);
            rock.position.set(bx + side * 0.8, 0.22, bz + 0.9);
            rock.scale.set(1.3, 0.65, 1.0);
            envGroup.add(rock);
            streamingScenery.push(rock);
        }
    }

    // ------------------------------------------------------------------
    // 3. Photorealistic 3D Nepali Deluxe Coach Bus with Gantabya Logo
    // ------------------------------------------------------------------
    function buildRealNepaliCoach() {
        const busRoot = new THREE.Group();
        const chassis = new THREE.Group();
        busRoot.add(chassis);

        const L = 8.4;   // Authentic full-size deluxe coach length
        const W = 2.38;  // Standard coach width

        // High-craft Automotive PBR Materials
        const paintWhite = new THREE.MeshPhysicalMaterial({
            color: 0xf9fcf9,
            roughness: 0.18,
            metalness: 0.06,
            clearcoat: 0.95,
            clearcoatRoughness: 0.10,
        });
        const paintGreen = new THREE.MeshPhysicalMaterial({
            color: 0x1b6649,
            roughness: 0.20,
            metalness: 0.22,
            clearcoat: 1.0,
            clearcoatRoughness: 0.08,
        });
        const accentTeal = new THREE.MeshPhysicalMaterial({
            color: 0x2a9d8f,
            roughness: 0.22,
            metalness: 0.25,
            clearcoat: 0.9,
        });
        const accentGold = new THREE.MeshStandardMaterial({
            color: 0xeab308,
            roughness: 0.28,
            metalness: 0.55,
        });
        // Realistic tinted panoramic glass (translucent so real interior seats show through!)
        const glassMat = new THREE.MeshPhysicalMaterial({
            color: 0x0f242c,
            roughness: 0.05,
            metalness: 0.10,
            clearcoat: 1.0,
            clearcoatRoughness: 0.04,
            transparent: true,
            opacity: 0.72,
        });
        const darkTrim = new THREE.MeshStandardMaterial({ color: 0x1c252c, roughness: 0.48, metalness: 0.35 });
        const rubberMat = new THREE.MeshStandardMaterial({ color: 0x14181b, roughness: 0.92, metalness: 0.04 });
        const alloyMat = new THREE.MeshStandardMaterial({ color: 0xe2e8f0, roughness: 0.14, metalness: 0.92 });
        const rotorMat = new THREE.MeshStandardMaterial({ color: 0x64748b, roughness: 0.35, metalness: 0.8 });
        const seatMat  = new THREE.MeshStandardMaterial({ color: 0x1f5f46, roughness: 0.82 });
        const headMat  = new THREE.MeshStandardMaterial({ color: 0xe6efe9, roughness: 0.85 });

        // Helper: Rounded aerodynamic coach section extruded across X
        function makeCoachSection(yMin, yMax, halfLen, width, bevel, frontRake) {
            const shape = new THREE.Shape();
            const r = 0.24;
            shape.moveTo(-halfLen + r, yMin);
            shape.lineTo(halfLen - r, yMin);
            shape.quadraticCurveTo(halfLen, yMin, halfLen, yMin + r);
            shape.lineTo(halfLen - frontRake, yMax - r);
            shape.quadraticCurveTo(halfLen - frontRake - 0.04, yMax, halfLen - frontRake - r - 0.04, yMax);
            shape.lineTo(-halfLen + r, yMax);
            shape.quadraticCurveTo(-halfLen, yMax, -halfLen, yMax - r);
            shape.lineTo(-halfLen, yMin + r);
            shape.quadraticCurveTo(-halfLen, yMin, -halfLen + r, yMin);

            const geo = new THREE.ExtrudeGeometry(shape, {
                depth: width - bevel * 2,
                bevelEnabled: true,
                bevelThickness: bevel,
                bevelSize: bevel,
                bevelSegments: 5,
                curveSegments: 14,
            });
            geo.translate(0, 0, -(width - bevel * 2) / 2);
            geo.rotateY(-Math.PI / 2);
            geo.computeVertexNormals();
            return geo;
        }

        // 1) Lower emerald-green body & luggage bay deck (y: 0.56 -> 1.50)
        const lowerHull = new THREE.Mesh(makeCoachSection(0.56, 1.50, L / 2, W, 0.08, 0.06), paintGreen);
        lowerHull.castShadow = !isMobile;
        lowerHull.receiveShadow = true;
        chassis.add(lowerHull);

        // 2) Upper roof crown & structural pillars (leaving true hollow interior cabin for seats!)
        const roofCrown = new THREE.Mesh(makeCoachSection(2.54, 2.94, L / 2 - 0.16, W - 0.04, 0.12, 0.10), paintGreen);
        roofCrown.castShadow = !isMobile;
        roofCrown.receiveShadow = true;
        chassis.add(roofCrown);

        // Rear solid engine/cabin bulkhead + white upper corners
        const rearWall = new THREE.Mesh(new THREE.BoxGeometry(W - 0.06, 1.12, 0.34), paintWhite);
        rearWall.position.set(0, 2.04, -L / 2 + 0.22);
        rearWall.castShadow = !isMobile;
        chassis.add(rearWall);

        // Front A-pillars & lower windshield cowl
        const frontCowl = new THREE.Mesh(new THREE.BoxGeometry(W - 0.04, 0.34, 0.24), paintWhite);
        frontCowl.position.set(0, 1.56, L / 2 - 0.16);
        chassis.add(frontCowl);

        // White side beltline trim + teal & gold swooshes
        const whiteBelt = new THREE.Mesh(new THREE.BoxGeometry(W + 0.025, 0.16, L - 0.30), paintWhite);
        whiteBelt.position.set(0, 1.50, -0.02);
        chassis.add(whiteBelt);

        const tealStripe = new THREE.Mesh(new THREE.BoxGeometry(W + 0.032, 0.09, L - 0.34), accentTeal);
        tealStripe.position.set(0, 1.38, -0.02);
        chassis.add(tealStripe);

        const goldStripe = new THREE.Mesh(new THREE.BoxGeometry(W + 0.036, 0.035, L - 0.32), accentGold);
        goldStripe.position.set(0, 1.30, -0.02);
        chassis.add(goldStripe);

        // Under-floor luggage bay panel seams & chrome latch handles
        for (let lz = -1.2; lz <= 1.2; lz += 1.2) {
            const seam = new THREE.Mesh(new THREE.BoxGeometry(W + 0.02, 0.72, 0.018), darkTrim);
            seam.position.set(0, 0.94, lz);
            chassis.add(seam);
        }
        [-0.6, 0.6].forEach((hz) => {
            [-1, 1].forEach((dir) => {
                const handle = new THREE.Mesh(new THREE.BoxGeometry(0.03, 0.045, 0.16), alloyMat);
                handle.position.set(dir * (W / 2 + 0.015), 0.76, hz);
                chassis.add(handle);
            });
        });

        // Sculpted dark wheel-well arch surrounds
        const archGeo = new THREE.CylinderGeometry(0.62, 0.62, 0.08, 20, 1, false, 0, Math.PI);
        archGeo.rotateZ(Math.PI / 2);
        [2.52, -2.35].forEach((wz) => {
            [-1, 1].forEach((dir) => {
                const arch = new THREE.Mesh(archGeo, darkTrim);
                arch.position.set(dir * (W / 2 + 0.005), 0.54, wz);
                arch.rotation.y = dir > 0 ? 0 : Math.PI;
                chassis.add(arch);
            });
        });

        // 3) REAL INTERIOR PASSENGER CABIN (visible through tinted glass!)
        const floorMesh = new THREE.Mesh(new THREE.BoxGeometry(W - 0.24, 0.08, L - 0.8), darkTrim);
        floorMesh.position.set(0, 1.54, -0.05);
        chassis.add(floorMesh);

        // 6 rows of 2+2 cushioned passenger seats with white headrests
        for (let row = 0; row < 6; row++) {
            const sz = -2.65 + row * 0.96;
            [-0.76, -0.34, 0.34, 0.76].forEach((sx) => {
                const back = new THREE.Mesh(new THREE.BoxGeometry(0.36, 0.62, 0.10), seatMat);
                back.position.set(sx, 1.98, sz);
                back.rotation.x = -0.12;
                chassis.add(back);
                const head = new THREE.Mesh(new THREE.BoxGeometry(0.30, 0.16, 0.11), headMat);
                head.position.set(sx, 2.30, sz - 0.03);
                chassis.add(head);
            });
        }
        // Driver seat & dashboard console + steering wheel
        const dash = new THREE.Mesh(new THREE.BoxGeometry(W - 0.32, 0.34, 0.52), darkTrim);
        dash.position.set(0, 1.66, L / 2 - 0.52);
        chassis.add(dash);
        const steering = new THREE.Mesh(new THREE.TorusGeometry(0.18, 0.025, 8, 18), darkTrim);
        steering.position.set(0.62, 1.88, L / 2 - 0.72);
        steering.rotation.x = 0.65;
        chassis.add(steering);

        // Soft warm interior ceiling light strip
        const cabinLightBar = new THREE.Mesh(
            new THREE.BoxGeometry(0.45, 0.04, L - 1.4),
            new THREE.MeshBasicMaterial({ color: 0xfff8e1 })
        );
        cabinLightBar.position.set(0, 2.52, -0.1);
        chassis.add(cabinLightBar);

        // 4) Flush Translucent Panoramic Windows + Slim Pillars + Entry Door
        [-1, 1].forEach((dir) => {
            const sideGlass = new THREE.Mesh(new THREE.BoxGeometry(0.03, 0.96, L - 0.92), glassMat);
            sideGlass.position.set(dir * (W / 2 - 0.01), 2.06, -0.10);
            chassis.add(sideGlass);
        });
        for (let pz = -3.35; pz <= 3.15; pz += 1.08) {
            const pillar = new THREE.Mesh(new THREE.BoxGeometry(W + 0.012, 0.98, 0.075), darkTrim);
            pillar.position.set(0, 2.06, pz);
            chassis.add(pillar);
        }

        // Front-left pneumatic passenger entry door frame
        const doorFrame = new THREE.Mesh(new THREE.BoxGeometry(0.04, 1.88, 0.86), darkTrim);
        doorFrame.position.set(-W / 2 - 0.005, 1.54, 3.22);
        chassis.add(doorFrame);
        const doorGlass = new THREE.Mesh(new THREE.BoxGeometry(0.05, 1.45, 0.70), glassMat);
        doorGlass.position.set(-W / 2 - 0.006, 1.66, 3.22);
        chassis.add(doorGlass);

        // Front raked panoramic windshield + twin wipers
        const frontGlass = new THREE.Mesh(new THREE.BoxGeometry(W - 0.16, 1.06, 0.05), glassMat);
        frontGlass.position.set(0, 2.06, L / 2 - 0.15);
        frontGlass.rotation.x = -0.14;
        chassis.add(frontGlass);

        [-0.46, 0.46].forEach((wx) => {
            const wiper = new THREE.Mesh(new THREE.BoxGeometry(0.64, 0.026, 0.025), darkTrim);
            wiper.position.set(wx, 1.60, L / 2 - 0.05);
            wiper.rotation.z = 0.16;
            chassis.add(wiper);
        });

        // Rear tinted window
        const rearGlass = new THREE.Mesh(new THREE.BoxGeometry(W - 0.34, 0.78, 0.05), glassMat);
        rearGlass.position.set(0, 2.12, -L / 2 + 0.04);
        chassis.add(rearGlass);

        // 5) REAL GANTABYA LOGO LIVERY (Sides, Front Emblem & Rear!)
        function createLogoLiveryTexture(logoImg) {
            const c = document.createElement('canvas');
            c.width = 1024;
            c.height = 256;
            const ctx = c.getContext('2d');
            ctx.clearRect(0, 0, 1024, 256);

            // Clean sleek white rounded pill badge so the real Gantabya logo pops sharply on emerald green
            const rx = 44, ry = 28, rw = 936, rh = 200, rad = 46;
            ctx.fillStyle = 'rgba(255, 255, 255, 0.96)';
            ctx.beginPath();
            ctx.moveTo(rx + rad, ry);
            ctx.lineTo(rx + rw - rad, ry);
            ctx.quadraticCurveTo(rx + rw, ry, rx + rw, ry + rad);
            ctx.lineTo(rx + rw, ry + rh - rad);
            ctx.quadraticCurveTo(rx + rw, ry + rh, rx + rw - rad, ry + rh);
            ctx.lineTo(rx + rad, ry + rh);
            ctx.quadraticCurveTo(rx, ry + rh, rx, ry + rh - rad);
            ctx.lineTo(rx, ry + rad);
            ctx.quadraticCurveTo(rx, ry, rx + rad, ry);
            ctx.closePath();
            ctx.fill();

            if (logoImg) {
                const maxW = 360, maxH = 152;
                const scale = Math.min(maxW / logoImg.width, maxH / logoImg.height);
                const dw = logoImg.width * scale;
                const dh = logoImg.height * scale;
                ctx.drawImage(logoImg, rx + 42, ry + (rh - dh) / 2, dw, dh);
                ctx.fillStyle = '#0f3d2c';
                ctx.font = '800 56px Inter, system-ui, sans-serif';
                ctx.textAlign = 'left';
                ctx.textBaseline = 'middle';
                ctx.fillText('GANTABYA', rx + 42 + dw + 34, ry + rh * 0.42);
                ctx.fillStyle = '#257353';
                ctx.font = '700 28px Inter, system-ui, sans-serif';
                ctx.fillText('NEPAL DELUXE YATAYAT', rx + 42 + dw + 36, ry + rh * 0.72);
            } else {
                ctx.fillStyle = '#0f3d2c';
                ctx.font = '800 72px Inter, system-ui, sans-serif';
                ctx.textAlign = 'center';
                ctx.textBaseline = 'middle';
                ctx.fillText('GANTABYA YATAYAT', 512, 128);
            }

            const tex = new THREE.CanvasTexture(c);
            tex.colorSpace = THREE.SRGBColorSpace;
            tex.anisotropy = 8;
            return tex;
        }

        function createFrontLogoPlate(logoImg) {
            const c = document.createElement('canvas');
            c.width = 512;
            c.height = 160;
            const ctx = c.getContext('2d');
            ctx.fillStyle = '#ffffff';
            ctx.fillRect(0, 0, 512, 160);
            if (logoImg) {
                const scale = Math.min(440 / logoImg.width, 130 / logoImg.height);
                const dw = logoImg.width * scale;
                const dh = logoImg.height * scale;
                ctx.drawImage(logoImg, (512 - dw) / 2, (160 - dh) / 2, dw, dh);
            } else {
                ctx.fillStyle = '#1b6649';
                ctx.font = '800 62px Inter, sans-serif';
                ctx.textAlign = 'center';
                ctx.textBaseline = 'middle';
                ctx.fillText('GANTABYA', 256, 82);
            }
            const tex = new THREE.CanvasTexture(c);
            tex.colorSpace = THREE.SRGBColorSpace;
            return tex;
        }

        const sideLogoMat = new THREE.MeshBasicMaterial({ map: createLogoLiveryTexture(null), transparent: true });
        const frontLogoMat = new THREE.MeshBasicMaterial({ map: createFrontLogoPlate(null) });

        // Place side logo panels on both sides
        [-1, 1].forEach((dir) => {
            const decal = new THREE.Mesh(new THREE.PlaneGeometry(3.4, 0.82), sideLogoMat);
            decal.position.set(dir * (W / 2 + 0.022), 0.96, -0.05);
            decal.rotation.y = dir > 0 ? Math.PI / 2 : -Math.PI / 2;
            chassis.add(decal);
        });

        // Front & rear Gantabya logo badges
        const frontBadge = new THREE.Mesh(new THREE.PlaneGeometry(0.96, 0.30), frontLogoMat);
        frontBadge.position.set(0, 1.38, L / 2 + 0.028);
        chassis.add(frontBadge);

        const rearBadge = new THREE.Mesh(new THREE.PlaneGeometry(1.10, 0.34), frontLogoMat);
        rearBadge.position.set(0, 1.36, -L / 2 - 0.025);
        rearBadge.rotation.y = Math.PI;
        chassis.add(rearBadge);

        // Load actual uploaded Gantabya site logo image asynchronously and swap textures live!
        if (logoUrl) {
            const img = new Image();
            img.crossOrigin = 'anonymous';
            img.onload = () => {
                sideLogoMat.map = createLogoLiveryTexture(img);
                sideLogoMat.needsUpdate = true;
                frontLogoMat.map = createFrontLogoPlate(img);
                frontLogoMat.needsUpdate = true;
            };
            img.src = logoUrl;
        }

        // Illuminated LED Front Destination Matrix
        const destCanvas = document.createElement('canvas');
        destCanvas.width = 512;
        destCanvas.height = 72;
        const dctx = destCanvas.getContext('2d');
        dctx.fillStyle = '#091712';
        dctx.fillRect(0, 0, 512, 72);
        dctx.fillStyle = '#fde047';
        dctx.font = '700 32px monospace';
        dctx.textAlign = 'center';
        dctx.textBaseline = 'middle';
        dctx.fillText('KATHMANDU  →  POKHARA', 256, 38);
        const destTex = new THREE.CanvasTexture(destCanvas);
        destTex.colorSpace = THREE.SRGBColorSpace;
        const destBoard = new THREE.Mesh(
            new THREE.BoxGeometry(1.74, 0.22, 0.05),
            new THREE.MeshStandardMaterial({ map: destTex, emissive: 0x453b10, emissiveIntensity: 0.65 })
        );
        destBoard.position.set(0, 2.66, L / 2 - 0.25);
        destBoard.rotation.x = -0.14;
        chassis.add(destBoard);

        // Nepali Commercial Red-and-White Number Plates (Front & Rear)
        function makePlateTexture() {
            const c = document.createElement('canvas');
            c.width = 256;
            c.height = 64;
            const ctx = c.getContext('2d');
            ctx.fillStyle = '#111827';
            ctx.fillRect(0, 0, 256, 64);
            ctx.strokeStyle = '#ffffff';
            ctx.lineWidth = 4;
            ctx.strokeRect(4, 4, 248, 56);
            ctx.fillStyle = '#ffffff';
            ctx.font = '800 30px monospace';
            ctx.textAlign = 'center';
            ctx.textBaseline = 'middle';
            ctx.fillText('BA 2 KHA 7874', 128, 34);
            const tex = new THREE.CanvasTexture(c);
            tex.colorSpace = THREE.SRGBColorSpace;
            return tex;
        }
        const plateMat = new THREE.MeshBasicMaterial({ map: makePlateTexture() });
        const fPlate = new THREE.Mesh(new THREE.PlaneGeometry(0.62, 0.16), plateMat);
        fPlate.position.set(0, 0.66, L / 2 + 0.14);
        chassis.add(fPlate);
        const rPlate = new THREE.Mesh(new THREE.PlaneGeometry(0.62, 0.16), plateMat);
        rPlate.position.set(0, 0.72, -L / 2 - 0.08);
        rPlate.rotation.y = Math.PI;
        chassis.add(rPlate);

        // Roof AC Unit + Chrome Roof Rails + Top Marker Lights
        const acPod = new THREE.Mesh(new THREE.BoxGeometry(1.42, 0.24, 2.35), paintGreen);
        acPod.position.set(0, 3.04, 0.25);
        acPod.castShadow = !isMobile;
        chassis.add(acPod);
        const acGrille = new THREE.Mesh(new THREE.BoxGeometry(1.24, 0.05, 2.02), darkTrim);
        acGrille.position.set(0, 3.16, 0.25);
        chassis.add(acGrille);

        const railGeo = new THREE.CylinderGeometry(0.025, 0.025, 5.8, 8);
        railGeo.rotateX(Math.PI / 2);
        [-0.92, 0.92].forEach((rx) => {
            const rail = new THREE.Mesh(railGeo, alloyMat);
            rail.position.set(rx, 2.98, -0.35);
            chassis.add(rail);
        });

        // Front Grille, Bumpers, Mirrors, Projector Headlights & Fog Lights
        const grille = new THREE.Mesh(new THREE.BoxGeometry(1.48, 0.34, 0.07), darkTrim);
        grille.position.set(0, 0.96, L / 2 + 0.01);
        chassis.add(grille);
        for (let gy = 0.86; gy <= 1.06; gy += 0.065) {
            const slat = new THREE.Mesh(new THREE.BoxGeometry(1.38, 0.018, 0.085), alloyMat);
            slat.position.set(0, gy, L / 2 + 0.014);
            chassis.add(slat);
        }

        const fBumper = new THREE.Mesh(new THREE.BoxGeometry(W + 0.06, 0.26, 0.22), darkTrim);
        fBumper.position.set(0, 0.58, L / 2 + 0.03);
        chassis.add(fBumper);

        const rBumper = new THREE.Mesh(new THREE.BoxGeometry(W + 0.04, 0.24, 0.16), darkTrim);
        rBumper.position.set(0, 0.58, -L / 2 - 0.01);
        chassis.add(rBumper);

        // Aerodynamic curved coach wing mirrors
        [-1, 1].forEach((dir) => {
            const armTop = new THREE.Mesh(new THREE.BoxGeometry(0.32, 0.04, 0.04), darkTrim);
            armTop.position.set(dir * (W / 2 + 0.14), 2.34, L / 2 - 0.18);
            chassis.add(armTop);
            const housing = new THREE.Mesh(new THREE.BoxGeometry(0.10, 0.44, 0.15), darkTrim);
            housing.position.set(dir * (W / 2 + 0.28), 2.14, L / 2 - 0.12);
            chassis.add(housing);
        });

        // Crystal LED Projector Headlights + Fog Lights
        const headlightMat = new THREE.MeshStandardMaterial({
            color: 0xffffff,
            emissive: 0xfff5d6,
            emissiveIntensity: 1.35,
            roughness: 0.08,
        });
        [-0.88, 0.88].forEach((hx) => {
            const bezel = new THREE.Mesh(new THREE.BoxGeometry(0.42, 0.20, 0.05), darkTrim);
            bezel.position.set(hx, 0.94, L / 2 + 0.01);
            chassis.add(bezel);
            const hl = new THREE.Mesh(new THREE.BoxGeometry(0.36, 0.14, 0.065), headlightMat);
            hl.position.set(hx, 0.94, L / 2 + 0.016);
            chassis.add(hl);
            const fog = new THREE.Mesh(new THREE.CylinderGeometry(0.06, 0.06, 0.05, 14), headlightMat);
            fog.rotation.x = Math.PI / 2;
            fog.position.set(hx * 0.95, 0.62, L / 2 + 0.13);
            chassis.add(fog);
        });

        const beamMat = new THREE.MeshBasicMaterial({
            color: 0xfff7cc,
            transparent: true,
            opacity: 0.03,
            depthWrite: false,
            blending: THREE.AdditiveBlending,
            side: THREE.DoubleSide,
        });
        const beamGeo = new THREE.ConeGeometry(1.75, 11.5, 20, 1, true);
        beamGeo.rotateX(-Math.PI / 2);
        [-0.88, 0.88].forEach((hx) => {
            const beam = new THREE.Mesh(beamGeo, beamMat);
            beam.position.set(hx, 0.72, L / 2 + 5.75);
            chassis.add(beam);
        });

        // Full-power 3D SpotLights mounted at front headlights (dramatically light up dark highway at night!)
        const headSpotLights = [];
        [-0.88, 0.88].forEach((hx) => {
            const spot = new THREE.SpotLight(0xfff5d6, 0, 62, Math.PI / 3.3, 0.48, 1.1);
            spot.position.set(hx, 0.96, L / 2 + 0.12);
            const target = new THREE.Object3D();
            target.position.set(hx * 0.6, -0.2, L / 2 + 22);
            chassis.add(target);
            spot.target = target;
            chassis.add(spot);
            headSpotLights.push(spot);
        });

        // Bright ground glow pool directly in front of the headlights for unmistakable night illumination
        const poolCanvas = document.createElement('canvas');
        poolCanvas.width = 256;
        poolCanvas.height = 512;
        const pctx = poolCanvas.getContext('2d');
        const pg = pctx.createRadialGradient(128, 420, 12, 128, 280, 240);
        pg.addColorStop(0.0, 'rgba(255, 248, 210, 0.95)');
        pg.addColorStop(0.45, 'rgba(255, 242, 185, 0.42)');
        pg.addColorStop(1.0, 'rgba(255, 240, 175, 0)');
        pctx.fillStyle = pg;
        pctx.fillRect(0, 0, 256, 512);
        const roadGlowMat = new THREE.MeshBasicMaterial({
            map: new THREE.CanvasTexture(poolCanvas),
            transparent: true,
            opacity: 0,
            depthWrite: false,
            blending: THREE.AdditiveBlending,
        });
        const roadGlow = new THREE.Mesh(new THREE.PlaneGeometry(5.8, 16.5), roadGlowMat);
        roadGlow.rotation.x = -Math.PI / 2;
        roadGlow.position.set(0, 0.03, L / 2 + 7.8);
        chassis.add(roadGlow);

        // Warm Interior Cabin PointLight (glows brightly through tinted windows at night)
        const cabinLight = new THREE.PointLight(0xffe6a3, 0, 10, 1.4);
        cabinLight.position.set(0, 2.32, 0.1);
        chassis.add(cabinLight);

        // Amber Turn-Signal Indicators & Roof Marker Lights
        const indMat = new THREE.MeshStandardMaterial({
            color: 0xf59e0b,
            emissive: 0xff8c00,
            emissiveIntensity: 0.18,
            roughness: 0.2,
        });
        const indGeo = new THREE.BoxGeometry(0.14, 0.11, 0.065);
        [
            [ 1.09, 0.94,  L / 2 + 0.015],
            [-1.09, 0.94,  L / 2 + 0.015],
            [ 1.04, 0.96, -L / 2 - 0.02],
            [-1.04, 0.96, -L / 2 - 0.02],
        ].forEach(([ix, iy, iz]) => {
            const ind = new THREE.Mesh(indGeo, indMat);
            ind.position.set(ix, iy, iz);
            chassis.add(ind);
        });

        // Rear LED Taillight Clusters + High-Mount Brake Strip
        const tailMat = new THREE.MeshStandardMaterial({
            color: 0xdc2626,
            emissive: 0xef4444,
            emissiveIntensity: 1.0,
            roughness: 0.18,
        });
        [-0.82, 0.82].forEach((tx) => {
            const tl = new THREE.Mesh(new THREE.BoxGeometry(0.38, 0.18, 0.06), tailMat);
            tl.position.set(tx, 0.96, -L / 2 - 0.018);
            chassis.add(tl);
        });
        const hiBrake = new THREE.Mesh(new THREE.BoxGeometry(0.90, 0.055, 0.05), tailMat);
        hiBrake.position.set(0, 2.74, -L / 2 + 0.05);
        chassis.add(hiBrake);

        // Soft Contact Ground Shadow under Bus
        const aoCanvas = document.createElement('canvas');
        aoCanvas.width = 256;
        aoCanvas.height = 512;
        const actx = aoCanvas.getContext('2d');
        const ag = actx.createRadialGradient(128, 256, 36, 128, 256, 126);
        ag.addColorStop(0, 'rgba(12, 28, 20, 0.44)');
        ag.addColorStop(0.65, 'rgba(12, 28, 20, 0.18)');
        ag.addColorStop(1, 'rgba(12, 28, 20, 0)');
        actx.fillStyle = ag;
        actx.fillRect(0, 0, 256, 512);
        const aoPlane = new THREE.Mesh(
            new THREE.PlaneGeometry(W + 1.2, L + 1.3),
            new THREE.MeshBasicMaterial({ map: new THREE.CanvasTexture(aoCanvas), transparent: true, depthWrite: false })
        );
        aoPlane.rotation.x = -Math.PI / 2;
        aoPlane.position.y = 0.018;
        busRoot.add(aoPlane);

        // 6) Realistic Multi-Spoke Alloy Wheels (wider dual-style rear tires + lug nuts + rotors)
        const wheelRadius = 0.52;
        const frontTireGeo = new THREE.CylinderGeometry(wheelRadius, wheelRadius, 0.34, 30);
        frontTireGeo.rotateZ(Math.PI / 2);
        const rearTireGeo = new THREE.CylinderGeometry(wheelRadius, wheelRadius, 0.46, 30);
        rearTireGeo.rotateZ(Math.PI / 2);
        const rimGeo = new THREE.CylinderGeometry(0.32, 0.32, 0.36, 22);
        rimGeo.rotateZ(Math.PI / 2);
        const rotorGeo = new THREE.CylinderGeometry(0.24, 0.24, 0.37, 18);
        rotorGeo.rotateZ(Math.PI / 2);
        const hubGeo = new THREE.CylinderGeometry(0.11, 0.11, 0.40, 14);
        hubGeo.rotateZ(Math.PI / 2);
        const spokeGeo = new THREE.BoxGeometry(0.375, 0.048, 0.54);

        const wheelsSpin = [];
        const frontPivots = [];

        function makeWheel(x, z, isFront) {
            const pivot = new THREE.Group();
            pivot.position.set(x, wheelRadius, z);

            const spin = new THREE.Group();
            const tire = new THREE.Mesh(isFront ? frontTireGeo : rearTireGeo, rubberMat);
            tire.castShadow = !isMobile;
            spin.add(tire);
            spin.add(new THREE.Mesh(rimGeo, alloyMat));
            spin.add(new THREE.Mesh(rotorGeo, rotorMat));
            spin.add(new THREE.Mesh(hubGeo, darkTrim));
            for (let s = 0; s < 5; s++) {
                const sp = new THREE.Mesh(spokeGeo, alloyMat);
                sp.rotation.x = (s * Math.PI) / 5;
                spin.add(sp);
            }
            pivot.add(spin);
            busRoot.add(pivot);
            wheelsSpin.push(spin);
            if (isFront) frontPivots.push(pivot);
        }

        makeWheel(-W / 2 + 0.14,  2.52, true);
        makeWheel( W / 2 - 0.14,  2.52, true);
        makeWheel(-W / 2 + 0.18, -2.35, false);
        makeWheel( W / 2 - 0.18, -2.35, false);

        return {
            root: busRoot,
            chassis,
            wheelsSpin,
            frontPivots,
            wheelRadius,
            headlightMat,
            beamMat,
            roadGlowMat,
            tailMat,
            indMat,
            headSpotLights,
            cabinLight,
        };
    }

    const bus = buildRealNepaliCoach();
    scene.add(bus.root);

    // ------------------------------------------------------------------
    // 4. Smooth 360° Orbital Camera + Mouse Parallax + Drag 360° + Horn
    // ------------------------------------------------------------------
    let orbitAngle = 0.68;
    let userOrbitOffset = 0;
    let targetOrbitOffset = 0;
    let mouseNormX = 0;
    let mouseNormY = 0;
    let smoothMouseX = 0;
    let smoothMouseY = 0;
    let isDragging = false;
    let dragStartX = 0;
    let dragStartOffset = 0;
    let lastMoveAt = 0;
    let isPointerInside = false;

    const orbitRadius = isMobile ? 15.2 : (isTablet ? 13.8 : 13.0);
    const baseCamY = isMobile ? 4.3 : 3.55;
    const lookTarget = new THREE.Vector3(0, 1.48, 0);

    function onPointerMove(ev) {
        const rect = heroEl.getBoundingClientRect();
        if (rect.width <= 0 || rect.height <= 0) return;
        mouseNormX = THREE.MathUtils.clamp(((ev.clientX - rect.left) / rect.width) * 2 - 1, -1, 1);
        mouseNormY = THREE.MathUtils.clamp(((ev.clientY - rect.top) / rect.height) * 2 - 1, -1, 1);
        lastMoveAt = performance.now();
        isPointerInside = true;

        if (isDragging) {
            targetOrbitOffset = dragStartOffset - (ev.clientX - dragStartX) * 0.008;
        }
    }

    function onPointerDown(ev) {
        if (ev.target && ev.target.closest('a, button, input, select, textarea, form, .gg-search-panel, .gg-cta-row')) {
            return;
        }
        isDragging = true;
        dragStartX = ev.clientX;
        dragStartOffset = targetOrbitOffset;
    }

    function onPointerUp() { isDragging = false; }
    function onPointerLeave() {
        isPointerInside = false;
        isDragging = false;
        mouseNormX = 0;
        mouseNormY = 0;
    }

    const raycaster = new THREE.Raycaster();
    const clickNdc = new THREE.Vector2();
    let flashUntil = 0;
    let audioCtx = null;

    function playPoliteHorn() {
        try {
            const Ctx = window.AudioContext || window.webkitAudioContext;
            if (!Ctx) return;
            if (!audioCtx) audioCtx = new Ctx();
            if (audioCtx.state === 'suspended') audioCtx.resume();
            const now = audioCtx.currentTime;
            [392, 493.88].forEach((freq) => {
                const osc = audioCtx.createOscillator();
                const gain = audioCtx.createGain();
                osc.type = 'triangle';
                osc.frequency.setValueAtTime(freq, now);
                gain.gain.setValueAtTime(0.0001, now);
                gain.gain.exponentialRampToValueAtTime(0.05, now + 0.03);
                gain.gain.exponentialRampToValueAtTime(0.0001, now + 0.26);
                osc.connect(gain);
                gain.connect(audioCtx.destination);
                osc.start(now);
                osc.stop(now + 0.28);
            });
        } catch (_) {}
    }

    function onHeroClick(ev) {
        if (ev.target && ev.target.closest('a, button, input, select, textarea, form, .gg-search-panel, .gg-cta-row')) {
            return;
        }
        const rect = heroEl.getBoundingClientRect();
        clickNdc.x = ((ev.clientX - rect.left) / rect.width) * 2 - 1;
        clickNdc.y = -((ev.clientY - rect.top) / rect.height) * 2 + 1;
        raycaster.setFromCamera(clickNdc, camera);
        if (raycaster.intersectObject(bus.root, true).length > 0) {
            flashUntil = performance.now() + 450;
            playPoliteHorn();
        }
    }

    heroEl.addEventListener('pointermove', onPointerMove, { passive: true });
    heroEl.addEventListener('pointerdown', onPointerDown, { passive: true });
    window.addEventListener('pointerup', onPointerUp, { passive: true });
    heroEl.addEventListener('pointerleave', onPointerLeave, { passive: true });
    heroEl.addEventListener('click', onHeroClick);

    // ------------------------------------------------------------------
    // 5. Day / Night Theme Sync & Delta-Time Full Animation Loop
    // ------------------------------------------------------------------
    let isNightMode = document.documentElement.getAttribute('data-theme') === 'dark';
    let nightMix = isNightMode ? 1 : 0;

    const dayFogColor   = new THREE.Color(0xedf5f1);
    const nightFogColor = new THREE.Color(0x02060e);
    const daySunColor   = new THREE.Color(0xfff9ec);
    const nightMoonCol  = new THREE.Color(0x6d9be0);

    function syncThemeState(dark) {
        isNightMode = !!dark;
        skyMat.map = isNightMode ? nightSkyTex : skyTex;
        skyMat.needsUpdate = true;
        // Turn off bright daytime studio reflection map in Night Mode so the whole world goes truly dark!
        scene.environment = isNightMode ? null : dayEnvTexture;
    }
    syncThemeState(isNightMode);

    function onThemeChange(ev) {
        syncThemeState(ev && ev.detail ? ev.detail.dark : (document.documentElement.getAttribute('data-theme') === 'dark'));
    }
    window.addEventListener('gg-theme-change', onThemeChange);

    let animId = 0;
    let isPaused = false;
    let elapsed = 0;
    let lastTime = performance.now();
    const driveSpeed = 11.2;

    function animate(now) {
        animId = requestAnimationFrame(animate);
        if (isPaused) return;

        const dt = Math.min((now - lastTime) / 1000, 0.05);
        lastTime = now;
        elapsed += dt;

        // Smoothly blend Day <-> Night atmosphere & bus lights
        const targetNight = isNightMode ? 1 : 0;
        nightMix += (targetNight - nightMix) * (1 - Math.exp(-3.5 * dt));

        scene.fog.color.copy(dayFogColor).lerp(nightFogColor, nightMix);
        scene.fog.density = THREE.MathUtils.lerp(0.0118, 0.0175, nightMix);
        sunLight.color.copy(daySunColor).lerp(nightMoonCol, nightMix);
        sunLight.intensity = THREE.MathUtils.lerp(1.85, 0.14, nightMix);
        hemiLight.intensity = THREE.MathUtils.lerp(0.95, 0.07, nightMix);
        rimLight.intensity = THREE.MathUtils.lerp(0.70, 0.08, nightMix);
        renderer.toneMappingExposure = THREE.MathUtils.lerp(1.08, 0.96, nightMix);

        starMat.opacity = nightMix * (0.88 + Math.sin(elapsed * 2.2) * 0.12);
        moonMat.opacity = nightMix * 0.96;
        winGlow.emissiveIntensity = THREE.MathUtils.lerp(0.22, 3.2, nightMix);

        if (!isPointerInside || (now - lastMoveAt > 2500)) {
            mouseNormX *= Math.exp(-1.1 * dt);
            mouseNormY *= Math.exp(-1.1 * dt);
        }
        const damp = 1 - Math.exp(-4.0 * dt);
        smoothMouseX += (mouseNormX - smoothMouseX) * damp;
        smoothMouseY += (mouseNormY - smoothMouseY) * damp;

        if (!isDragging) {
            orbitAngle += dt * 0.22; // Smooth continuous 360° showcase
        }
        userOrbitOffset += (targetOrbitOffset - userOrbitOffset) * (1 - Math.exp(-6.0 * dt));
        const finalAngle = orbitAngle + userOrbitOffset + smoothMouseX * 0.48;

        // Scroll highway asphalt, grass, guardrail posts & roadside village/jungle smoothly
        roadTex.offset.y -= (driveSpeed * dt) * 0.16;
        groundTex.offset.y -= (driveSpeed * dt) * 0.133;
        for (let i = 0; i < streamingPosts.length; i++) {
            streamingPosts[i].position.z -= driveSpeed * dt;
            if (streamingPosts[i].position.z < -postSpan / 2) {
                streamingPosts[i].position.z += postSpan;
            }
        }
        for (let i = 0; i < streamingScenery.length; i++) {
            streamingScenery[i].position.z -= driveSpeed * dt;
            if (streamingScenery[i].position.z < -scenerySpan / 2) {
                streamingScenery[i].position.z += scenerySpan;
            }
        }

        // Spin all 4 multi-spoke alloy wheels synced to road speed
        const dWheel = (driveSpeed * dt) / bus.wheelRadius;
        for (let i = 0; i < bus.wheelsSpin.length; i++) {
            bus.wheelsSpin[i].rotation.x += dWheel;
        }

        // Subtle mouse-reactive front wheel steering & lane sway
        const steer = THREE.MathUtils.clamp(-smoothMouseX * 0.16, -0.22, 0.22);
        for (let i = 0; i < bus.frontPivots.length; i++) {
            bus.frontPivots[i].rotation.y = steer;
        }
        bus.root.position.x = THREE.MathUtils.lerp(bus.root.position.x, smoothMouseX * 0.38, 1 - Math.exp(-4.0 * dt));

        // Realistic air-suspension breathing & subtle highway roll
        bus.chassis.position.y = Math.sin(elapsed * 6.2) * 0.02 + Math.sin(elapsed * 2.6) * 0.014;
        bus.chassis.rotation.z = THREE.MathUtils.lerp(bus.chassis.rotation.z, smoothMouseX * 0.03, 1 - Math.exp(-5.0 * dt));
        bus.chassis.rotation.x = Math.sin(elapsed * 3.1) * 0.005;

        // Headlights: FULL-BLAST beams, road glow pool & SpotLights in Night Mode (+ flash on click)
        const isFlashing = now < flashUntil;
        const baseHeadEmissive = THREE.MathUtils.lerp(0.85, 8.5, nightMix);
        const baseBeamOpacity  = THREE.MathUtils.lerp(0.02, 0.36, nightMix);
        const spotIntensity    = THREE.MathUtils.lerp(0, 260, nightMix) + (isFlashing ? 120 : 0);

        bus.headlightMat.emissiveIntensity = isFlashing ? 11.0 : baseHeadEmissive;
        bus.beamMat.opacity = isFlashing ? 0.52 : baseBeamOpacity;
        bus.roadGlowMat.opacity = isFlashing ? 0.95 : THREE.MathUtils.lerp(0, 0.85, nightMix);
        bus.tailMat.emissiveIntensity = THREE.MathUtils.lerp(0.95, 4.2, nightMix);
        bus.cabinLight.intensity = THREE.MathUtils.lerp(0, 10.5, nightMix);
        for (let i = 0; i < bus.headSpotLights.length; i++) {
            bus.headSpotLights[i].intensity = spotIntensity;
        }

        const steerBlink = Math.abs(smoothMouseX) > 0.52 && Math.sin(elapsed * 10) > 0;
        bus.indMat.emissiveIntensity = steerBlink ? 2.6 : 0.18;

        const camY = THREE.MathUtils.clamp(baseCamY - smoothMouseY * 1.45, 1.85, 6.2);
        camera.position.set(
            Math.sin(finalAngle) * orbitRadius,
            camY,
            Math.cos(finalAngle) * orbitRadius
        );
        camera.lookAt(lookTarget);

        renderer.render(scene, camera);
    }

    animId = requestAnimationFrame(animate);

    // ------------------------------------------------------------------
    // 6. Resize, Visibility Pause & Cleanup
    // ------------------------------------------------------------------
    function handleResize() {
        const w = heroEl.clientWidth || window.innerWidth;
        const h = Math.max(1, heroEl.clientHeight || window.innerHeight);
        camera.aspect = w / h;
        camera.updateProjectionMatrix();
        renderer.setSize(w, h);
    }

    const ro = typeof ResizeObserver !== 'undefined' ? new ResizeObserver(handleResize) : null;
    if (ro) ro.observe(heroEl);
    window.addEventListener('resize', handleResize);

    function onVisibilityChange() {
        isPaused = document.hidden;
        if (!isPaused) lastTime = performance.now();
    }
    document.addEventListener('visibilitychange', onVisibilityChange);

    window.addEventListener('beforeunload', () => {
        cancelAnimationFrame(animId);
        if (ro) ro.disconnect();
        window.removeEventListener('resize', handleResize);
        window.removeEventListener('gg-theme-change', onThemeChange);
        document.removeEventListener('visibilitychange', onVisibilityChange);
        heroEl.removeEventListener('pointermove', onPointerMove);
        heroEl.removeEventListener('pointerdown', onPointerDown);
        window.removeEventListener('pointerup', onPointerUp);
        heroEl.removeEventListener('pointerleave', onPointerLeave);
        heroEl.removeEventListener('click', onHeroClick);
        renderer.dispose();
    });
})();
