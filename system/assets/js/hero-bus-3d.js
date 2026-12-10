/**
 * Gantabya Interactive 3D Nepali Bus Hero Background
 * Modular Three.js scene:
 *  - buildNepalLandscape(): Himalayas, terraced green hills, village houses, pine trees, clouds
 *  - buildCurvedMountainRoad(): Smooth closed hillside valley CatmullRomCurve3 road with markings & bollards
 *  - buildNepaliBus(): Custom realistic Nepali Yatayat passenger bus (green/white/blue, roof rack, destination board, rotating & steering wheels, headlights, blinking indicators)
 *  - MouseReactiveCamera: Smooth damped mouse parallax + gentle steering influence + auto-return to neutral
 *  - Optional click-on-bus: Brief headlight flash + gentle Web Audio horn (strictly user-initiated, never blocks UI)
 */
(async function initGantabyaHero3D() {
    const container = document.getElementById('ggHeroBus3D');
    const heroEl = container ? container.closest('.gg-hero') : null;
    if (!container || !heroEl) return;

    // Respect reduced motion preference
    if (window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
        return;
    }

    // Graceful WebGL availability check (fallback stays on existing sage-green CSS background)
    const testCanvas = document.createElement('canvas');
    const gl = testCanvas.getContext('webgl2') || testCanvas.getContext('webgl');
    if (!gl) return;

    // Load Three.js with dual-CDN fallback so the hero stays rock-solid
    let THREE;
    try {
        THREE = await import('https://cdn.jsdelivr.net/npm/three@0.160.0/build/three.module.js');
    } catch (_) {
        try {
            THREE = await import('https://unpkg.com/three@0.160.0/build/three.module.js');
        } catch (__) {
            return; // Graceful fallback to existing sage-green CSS hero
        }
    }

    const width0 = heroEl.clientWidth || window.innerWidth;
    const isMobile = width0 < 640;
    const isTablet = width0 >= 640 && width0 < 1024;
    const maxDpr = isMobile ? 1 : (isTablet ? 1.35 : 1.75);

    // ------------------------------------------------------------------
    // 1. Renderer, Scene & Soft Daylight Atmosphere
    // ------------------------------------------------------------------
    const renderer = new THREE.WebGLRenderer({
        antialias: !isMobile,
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
    scene.fog = new THREE.FogExp2(0xeaf5ef, 0.0112);

    const camera = new THREE.PerspectiveCamera(
        isMobile ? 48 : 39,
        heroEl.clientWidth / Math.max(1, heroEl.clientHeight),
        0.5,
        240
    );
    const baseCamPos = new THREE.Vector3(0, isMobile ? 11.5 : 9.4, isMobile ? 27 : 23.5);
    const baseLookAt = new THREE.Vector3(0, 1.4, -4.5);
    camera.position.copy(baseCamPos);
    camera.lookAt(baseLookAt);

    // Natural Nepal daylight lighting
    const hemiLight = new THREE.HemisphereLight(0xdff3ff, 0x7eb38a, 1.15);
    hemiLight.position.set(0, 40, 0);
    scene.add(hemiLight);

    const sunLight = new THREE.DirectionalLight(0xfffaf0, 1.35);
    sunLight.position.set(26, 36, 22);
    if (!isMobile) {
        sunLight.castShadow = true;
        sunLight.shadow.mapSize.set(isTablet ? 1024 : 2048, isTablet ? 1024 : 2048);
        sunLight.shadow.camera.near = 5;
        sunLight.shadow.camera.far = 110;
        const d = 34;
        sunLight.shadow.camera.left = -d;
        sunLight.shadow.camera.right = d;
        sunLight.shadow.camera.top = d;
        sunLight.shadow.camera.bottom = -d;
        sunLight.shadow.bias = -0.0006;
    }
    scene.add(sunLight);

    const rimLight = new THREE.DirectionalLight(0xbbe4f7, 0.45);
    rimLight.position.set(-28, 18, -22);
    scene.add(rimLight);

    // ------------------------------------------------------------------
    // 2. Curved Rural Nepal Mountain Road (Closed Valley Loop)
    // ------------------------------------------------------------------
    const roadWaypoints = [
        new THREE.Vector3(-22, 0.35,  3.2),
        new THREE.Vector3(-11, 0.20,  5.6),
        new THREE.Vector3(  0, 0.15,  4.2),
        new THREE.Vector3( 11, 0.30,  5.4),
        new THREE.Vector3( 21, 0.85,  1.2),
        new THREE.Vector3( 24, 1.85, -7.8),
        new THREE.Vector3( 15, 2.55, -15.2),
        new THREE.Vector3(  2, 2.75, -17.0),
        new THREE.Vector3(-12, 2.45, -15.4),
        new THREE.Vector3(-23, 1.65, -8.5),
    ];
    const roadCurve = new THREE.CatmullRomCurve3(roadWaypoints, true, 'catmullrom', 0.5);

    function buildCurvedMountainRoad(curve) {
        const group = new THREE.Group();
        const segs = isMobile ? 140 : 240;
        const roadWidth = 3.1;
        const shoulderWidth = 3.95;

        function buildRibbon(width, yOffset, material, receiveShadow = true) {
            const positions = [];
            const uvs = [];
            const indices = [];
            const up = new THREE.Vector3(0, 1, 0);

            for (let i = 0; i <= segs; i++) {
                const u = i / segs;
                const pt = curve.getPointAt(u);
                const tan = curve.getTangentAt(u).normalize();
                const right = new THREE.Vector3().crossVectors(tan, up).normalize();

                const leftPt = pt.clone().addScaledVector(right, -width * 0.5);
                const rightPt = pt.clone().addScaledVector(right, width * 0.5);
                positions.push(
                    leftPt.x, leftPt.y + yOffset, leftPt.z,
                    rightPt.x, rightPt.y + yOffset, rightPt.z
                );
                uvs.push(0, u * 40, 1, u * 40);

                if (i < segs) {
                    const a = i * 2;
                    const b = a + 1;
                    const c = a + 2;
                    const d = a + 3;
                    indices.push(a, c, b, b, c, d);
                }
            }

            const geom = new THREE.BufferGeometry();
            geom.setAttribute('position', new THREE.Float32BufferAttribute(positions, 3));
            geom.setAttribute('uv', new THREE.Float32BufferAttribute(uvs, 2));
            geom.setIndex(indices);
            geom.computeVertexNormals();

            const mesh = new THREE.Mesh(geom, material);
            mesh.receiveShadow = receiveShadow;
            return mesh;
        }

        // Earth / gravel shoulder beneath asphalt
        const shoulderMat = new THREE.MeshStandardMaterial({
            color: 0xc2c9b8,
            roughness: 0.96,
            metalness: 0.0,
        });
        group.add(buildRibbon(shoulderWidth, -0.04, shoulderMat, true));

        // Asphalt surface with procedural crisp center dashes & subtle edge lines
        const roadCanvas = document.createElement('canvas');
        roadCanvas.width = 256;
        roadCanvas.height = 512;
        const rctx = roadCanvas.getContext('2d');
        rctx.fillStyle = '#475561';
        rctx.fillRect(0, 0, 256, 512);
        // Subtle tarmac speckle
        rctx.fillStyle = 'rgba(255,255,255,0.035)';
        for (let i = 0; i < 450; i++) {
            rctx.fillRect(Math.random() * 256, Math.random() * 512, 2, 2);
        }
        // Soft edge lines
        rctx.fillStyle = 'rgba(241, 245, 249, 0.55)';
        rctx.fillRect(14, 0, 5, 512);
        rctx.fillRect(237, 0, 5, 512);
        // Center dashed line
        rctx.fillStyle = 'rgba(255, 255, 255, 0.85)';
        for (let y = 24; y < 512; y += 96) {
            rctx.fillRect(124, y, 8, 48);
        }
        const roadTex = new THREE.CanvasTexture(roadCanvas);
        roadTex.wrapS = THREE.RepeatWrapping;
        roadTex.wrapT = THREE.RepeatWrapping;
        roadTex.colorSpace = THREE.SRGBColorSpace;
        roadTex.anisotropy = 4;

        const asphaltMat = new THREE.MeshStandardMaterial({
            map: roadTex,
            roughness: 0.86,
            metalness: 0.04,
        });
        group.add(buildRibbon(roadWidth, 0.02, asphaltMat, true));

        // Nepali hillside road safety bollards (white with red top band)
        const bollardCount = isMobile ? 20 : 34;
        const postGeo = new THREE.CylinderGeometry(0.08, 0.1, 0.52, 8);
        const postWhite = new THREE.MeshStandardMaterial({ color: 0xf4f7f5, roughness: 0.65 });
        const capGeo = new THREE.CylinderGeometry(0.083, 0.083, 0.14, 8);
        const capRed = new THREE.MeshStandardMaterial({ color: 0xdc4a38, roughness: 0.55 });
        const up = new THREE.Vector3(0, 1, 0);

        for (let i = 0; i < bollardCount; i++) {
            const u = i / bollardCount;
            const pt = curve.getPointAt(u);
            const tan = curve.getTangentAt(u).normalize();
            const right = new THREE.Vector3().crossVectors(tan, up).normalize();
            const side = (i % 2 === 0) ? 1 : -1;
            const pos = pt.clone().addScaledVector(right, side * (roadWidth * 0.5 + 0.32));

            const post = new THREE.Mesh(postGeo, postWhite);
            post.position.set(pos.x, pos.y + 0.24, pos.z);
            post.castShadow = !isMobile;
            const cap = new THREE.Mesh(capGeo, capRed);
            cap.position.y = 0.16;
            post.add(cap);
            group.add(post);
        }

        return group;
    }

    const roadGroup = buildCurvedMountainRoad(roadCurve);
    scene.add(roadGroup);

    // ------------------------------------------------------------------
    // 3. Scenic Rural Nepal Landscape (Hills, Himalayas, Village, Trees)
    // ------------------------------------------------------------------
    function distanceToRoad(x, z, samples) {
        let minDist = Infinity;
        let nearestY = 0;
        for (let i = 0; i < samples.length; i++) {
            const dx = x - samples[i].x;
            const dz = z - samples[i].z;
            const d2 = dx * dx + dz * dz;
            if (d2 < minDist) {
                minDist = d2;
                nearestY = samples[i].y;
            }
        }
        return { dist: Math.sqrt(minDist), roadY: nearestY };
    }

    const roadSamples = [];
    for (let i = 0; i < 120; i++) {
        roadSamples.push(roadCurve.getPointAt(i / 120));
    }

    function terrainHeight(x, z) {
        const { dist, roadY } = distanceToRoad(x, z, roadSamples);
        // Natural rolling Nepali hills
        const baseHills =
            Math.sin(x * 0.085) * Math.cos(z * 0.075) * 1.9 +
            Math.sin(x * 0.045 + 1.4) * 1.45 +
            Math.max(0, (-z - 14) * 0.22);

        // Smoothly flatten terrain to match road elevation within road corridor
        const blend = THREE.MathUtils.smoothstep(dist, 2.2, 6.2);
        return THREE.MathUtils.lerp(roadY - 0.12, baseHills, blend);
    }

    function buildNepalLandscape() {
        const group = new THREE.Group();

        // Sculpted sage-green valley & terraced hills
        const tSegs = isMobile ? 48 : 88;
        const terrainGeo = new THREE.PlaneGeometry(150, 120, tSegs, tSegs);
        terrainGeo.rotateX(-Math.PI / 2);
        const pos = terrainGeo.attributes.position;
        const colors = new Float32Array(pos.count * 3);
        const cLow = new THREE.Color(0xcce4cc);
        const cMid = new THREE.Color(0x8ec29b);
        const cHigh = new THREE.Color(0x52936f);
        const tmpC = new THREE.Color();

        for (let i = 0; i < pos.count; i++) {
            const x = pos.getX(i);
            const z = pos.getZ(i) - 16;
            const y = terrainHeight(x, z);
            pos.setXYZ(i, x, y, z);

            const t = THREE.MathUtils.clamp((y + 1.2) / 7.5, 0, 1);
            if (t < 0.5) {
                tmpC.copy(cLow).lerp(cMid, t * 2);
            } else {
                tmpC.copy(cMid).lerp(cHigh, (t - 0.5) * 2);
            }
            colors[i * 3] = tmpC.r;
            colors[i * 3 + 1] = tmpC.g;
            colors[i * 3 + 2] = tmpC.b;
        }
        terrainGeo.setAttribute('color', new THREE.BufferAttribute(colors, 3));
        terrainGeo.computeVertexNormals();

        const terrainMat = new THREE.MeshStandardMaterial({
            vertexColors: true,
            roughness: 0.94,
            metalness: 0.0,
        });
        const terrainMesh = new THREE.Mesh(terrainGeo, terrainMat);
        terrainMesh.receiveShadow = true;
        group.add(terrainMesh);

        // Distant Himalayan Mountain Silhouettes (snow-capped peaks)
        const himalayaGroup = new THREE.Group();
        const peaks = [
            { x: -48, z: -64, r: 22, h: 26 },
            { x: -25, z: -72, r: 26, h: 33 },
            { x:  -2, z: -76, r: 28, h: 36 },
            { x:  23, z: -70, r: 25, h: 31 },
            { x:  47, z: -62, r: 22, h: 25 },
            { x: -64, z: -54, r: 19, h: 20 },
            { x:  65, z: -52, r: 20, h: 22 },
        ];
        const rockMat = new THREE.MeshStandardMaterial({
            color: 0x9abfd0,
            roughness: 0.95,
            flatShading: true,
        });
        const snowMat = new THREE.MeshStandardMaterial({
            color: 0xf7fbfe,
            roughness: 0.72,
            flatShading: true,
        });

        peaks.forEach((pk, idx) => {
            const mGeo = new THREE.ConeGeometry(pk.r, pk.h, 6);
            const mMesh = new THREE.Mesh(mGeo, rockMat);
            mMesh.position.set(pk.x, pk.h * 0.42 - 1, pk.z);
            mMesh.rotation.y = idx * 0.65;
            himalayaGroup.add(mMesh);

            const capGeo = new THREE.ConeGeometry(pk.r * 0.42, pk.h * 0.42, 6);
            const capMesh = new THREE.Mesh(capGeo, snowMat);
            capMesh.position.set(pk.x, pk.h * 0.71 - 0.85, pk.z);
            capMesh.rotation.y = idx * 0.65;
            himalayaGroup.add(capMesh);
        });
        group.add(himalayaGroup);

        // Midground Lush Green Hills (silhouette ridges)
        const ridgeMat = new THREE.MeshStandardMaterial({
            color: 0x6ea884,
            roughness: 0.92,
            flatShading: true,
        });
        const ridges = [
            { x: -34, z: -34, r: 16, h: 11 },
            { x: -12, z: -38, r: 19, h: 13 },
            { x:  14, z: -36, r: 18, h: 12.5 },
            { x:  36, z: -32, r: 16, h: 10.5 },
        ];
        ridges.forEach((rg, i) => {
            const g = new THREE.ConeGeometry(rg.r, rg.h, 7);
            const m = new THREE.Mesh(g, ridgeMat);
            m.position.set(rg.x, rg.h * 0.35 - 0.5, rg.z);
            m.rotation.y = i * 0.9;
            group.add(m);
        });

        // Traditional Nepali Village Houses
        function createVillageHouse(scale, roofColor) {
            const h = new THREE.Group();
            const wallMat = new THREE.MeshStandardMaterial({ color: 0xf4efe4, roughness: 0.88 });
            const baseMat = new THREE.MeshStandardMaterial({ color: 0xb9825c, roughness: 0.92 });
            const roofMat = new THREE.MeshStandardMaterial({ color: roofColor, roughness: 0.75 });
            const winMat  = new THREE.MeshStandardMaterial({ color: 0x3b4d44, roughness: 0.4 });

            // Mud-ochre lower plinth
            const plinth = new THREE.Mesh(new THREE.BoxGeometry(2.1, 0.55, 1.6), baseMat);
            plinth.position.y = 0.275;
            plinth.castShadow = !isMobile;
            plinth.receiveShadow = true;
            h.add(plinth);

            // Whitewashed upper wall
            const walls = new THREE.Mesh(new THREE.BoxGeometry(2.04, 1.05, 1.54), wallMat);
            walls.position.y = 1.05;
            walls.castShadow = !isMobile;
            walls.receiveShadow = true;
            h.add(walls);

            // Sloped pitched roof
            const roof = new THREE.Mesh(new THREE.ConeGeometry(1.75, 0.95, 4), roofMat);
            roof.position.y = 2.02;
            roof.rotation.y = Math.PI / 4;
            roof.scale.set(1.05, 1, 0.85);
            roof.castShadow = !isMobile;
            h.add(roof);

            // Tiny windows
            [-0.48, 0.48].forEach((wx) => {
                const win = new THREE.Mesh(new THREE.BoxGeometry(0.32, 0.34, 0.08), winMat);
                win.position.set(wx, 1.05, 0.77);
                h.add(win);
            });

            h.scale.setScalar(scale);
            return h;
        }

        const houseSpots = isMobile
            ? [
                { x: -12, z: -6.5, s: 0.85, rot: 0.4, c: 0xc86d51 },
                { x:  12, z: -7.0, s: 0.88, rot: -0.5, c: 0x4b778d },
                { x:   0, z: -22.5, s: 0.95, rot: 0.15, c: 0xb85d43 },
              ]
            : [
                { x: -12.5, z: -6.2, s: 0.90, rot: 0.35, c: 0xc86d51 },
                { x:  -8.2, z: -8.6, s: 0.78, rot: 0.15, c: 0x5c7c89 },
                { x:  11.5, z: -6.4, s: 0.92, rot: -0.45, c: 0xb85d43 },
                { x:  15.5, z: -9.5, s: 0.76, rot: -0.7, c: 0x4b778d },
                { x:  -1.5, z: -22.8, s: 0.95, rot: 0.1, c: 0xc86d51 },
                { x:   4.2, z: -23.5, s: 0.82, rot: -0.2, c: 0x627c6c },
              ];

        houseSpots.forEach((hs) => {
            const house = createVillageHouse(hs.s, hs.c);
            const y = terrainHeight(hs.x, hs.z);
            house.position.set(hs.x, y - 0.05, hs.z);
            house.rotation.y = hs.rot;
            group.add(house);
        });

        // Pine & Hill Trees (placed outside the road corridor)
        const trunkMat = new THREE.MeshStandardMaterial({ color: 0x6b4f3a, roughness: 0.95 });
        const pineMat1 = new THREE.MeshStandardMaterial({ color: 0x2e7d5b, roughness: 0.88, flatShading: true });
        const pineMat2 = new THREE.MeshStandardMaterial({ color: 0x3f8f69, roughness: 0.88, flatShading: true });

        function createPineTree(scale, alt) {
            const t = new THREE.Group();
            const trunk = new THREE.Mesh(new THREE.CylinderGeometry(0.11, 0.16, 0.9, 6), trunkMat);
            trunk.position.y = 0.45;
            t.add(trunk);

            const mat = alt ? pineMat2 : pineMat1;
            const c1 = new THREE.Mesh(new THREE.ConeGeometry(0.88, 1.55, 7), mat);
            c1.position.y = 1.45;
            c1.castShadow = !isMobile;
            t.add(c1);

            const c2 = new THREE.Mesh(new THREE.ConeGeometry(0.65, 1.25, 7), mat);
            c2.position.y = 2.35;
            c2.castShadow = !isMobile;
            t.add(c2);

            t.scale.setScalar(scale);
            return t;
        }

        // Deterministic seeded placement so trees never spawn on the road
        let seed = 42;
        function rand() {
            seed = (seed * 16807) % 2147483647;
            return (seed - 1) / 2147483646;
        }
        const treeTarget = isMobile ? 28 : (isTablet ? 52 : 76);
        let placed = 0;
        let attempts = 0;
        while (placed < treeTarget && attempts < 500) {
            attempts++;
            const tx = (rand() - 0.5) * 68;
            const tz = -30 + rand() * 44;
            const { dist } = distanceToRoad(tx, tz, roadSamples);
            if (dist < 3.6) continue;
            // Avoid blocking the immediate center camera lens
            if (Math.abs(tx) < 6 && tz > 7) continue;

            const ty = terrainHeight(tx, tz);
            const tree = createPineTree(0.75 + rand() * 0.65, placed % 2 === 0);
            tree.position.set(tx, ty - 0.08, tz);
            tree.rotation.y = rand() * Math.PI * 2;
            group.add(tree);
            placed++;
        }

        // Soft drifting clouds
        const cloudGroup = new THREE.Group();
        const cloudMat = new THREE.MeshStandardMaterial({
            color: 0xffffff,
            roughness: 0.95,
            transparent: true,
            opacity: 0.72,
        });
        const cloudSpecs = [
            { x: -24, y: 17.5, z: -38, s: 1.4 },
            { x:   4, y: 19.5, z: -46, s: 1.7 },
            { x:  28, y: 16.8, z: -34, s: 1.3 },
        ];
        cloudSpecs.forEach((cs) => {
            const c = new THREE.Group();
            [[-1.4, 0, 0, 1.1], [0, 0.45, 0, 1.45], [1.45, 0.05, 0, 1.05]].forEach(([cx, cy, cz, cr]) => {
                const puff = new THREE.Mesh(new THREE.SphereGeometry(cr, 10, 8), cloudMat);
                puff.position.set(cx, cy, cz);
                puff.scale.set(1.25, 0.72, 0.9);
                c.add(puff);
            });
            c.position.set(cs.x, cs.y, cs.z);
            c.scale.setScalar(cs.s);
            c.userData.speed = 0.25 + Math.random() * 0.2;
            cloudGroup.add(c);
        });
        group.add(cloudGroup);

        return { group, cloudGroup };
    }

    const { group: landscapeGroup, cloudGroup } = buildNepalLandscape();
    scene.add(landscapeGroup);

    // ------------------------------------------------------------------
    // 4. Realistic Custom 3D Nepali Passenger Bus
    // ------------------------------------------------------------------
    function buildNepaliBus() {
        const busRoot = new THREE.Group();
        const chassis = new THREE.Group();
        busRoot.add(chassis);

        // Materials — authentic Nepali Yatayat green, white & subtle sky-blue accents
        const bodyWhite = new THREE.MeshStandardMaterial({ color: 0xf7fbf8, roughness: 0.36, metalness: 0.08 });
        const bodyGreen = new THREE.MeshStandardMaterial({ color: 0x257353, roughness: 0.38, metalness: 0.12 });
        const accentBlue = new THREE.MeshStandardMaterial({ color: 0x3898c9, roughness: 0.34, metalness: 0.18 });
        const accentGold = new THREE.MeshStandardMaterial({ color: 0xe3a02b, roughness: 0.4, metalness: 0.25 });
        const glassMat = new THREE.MeshStandardMaterial({ color: 0x1e353d, roughness: 0.12, metalness: 0.55 });
        const darkMetal = new THREE.MeshStandardMaterial({ color: 0x273138, roughness: 0.55, metalness: 0.45 });
        const chromeMat = new THREE.MeshStandardMaterial({ color: 0xd9e2e6, roughness: 0.2, metalness: 0.85 });
        const tireMat = new THREE.MeshStandardMaterial({ color: 0x1f2428, roughness: 0.9, metalness: 0.05 });

        // Lower green hull
        const lowerBody = new THREE.Mesh(new THREE.BoxGeometry(1.52, 0.62, 4.38), bodyGreen);
        lowerBody.position.set(0, 0.64, 0);
        lowerBody.castShadow = !isMobile;
        lowerBody.receiveShadow = true;
        chassis.add(lowerBody);

        // Upper white passenger cabin
        const upperBody = new THREE.Mesh(new THREE.BoxGeometry(1.48, 0.78, 4.30), bodyWhite);
        upperBody.position.set(0, 1.32, -0.02);
        upperBody.castShadow = !isMobile;
        upperBody.receiveShadow = true;
        chassis.add(upperBody);

        // Subtle sky-blue & gold Nepali Yatayat side stripes
        const blueStripe = new THREE.Mesh(new THREE.BoxGeometry(1.545, 0.11, 4.36), accentBlue);
        blueStripe.position.set(0, 0.94, 0);
        chassis.add(blueStripe);

        const goldStripe = new THREE.Mesh(new THREE.BoxGeometry(1.55, 0.045, 4.36), accentGold);
        goldStripe.position.set(0, 0.86, 0);
        chassis.add(goldStripe);

        // Rounded roof cap
        const roof = new THREE.Mesh(new THREE.BoxGeometry(1.42, 0.1, 4.18), bodyWhite);
        roof.position.set(0, 1.74, -0.02);
        chassis.add(roof);

        // Nepali roof luggage carrier rack
        const rackGroup = new THREE.Group();
        const railGeoLong = new THREE.CylinderGeometry(0.022, 0.022, 3.1, 6);
        railGeoLong.rotateX(Math.PI / 2);
        [-0.58, 0.58].forEach((rx) => {
            const rail = new THREE.Mesh(railGeoLong, chromeMat);
            rail.position.set(rx, 1.88, -0.2);
            rackGroup.add(rail);
            for (let rz = -1.5; rz <= 1.1; rz += 0.65) {
                const post = new THREE.Mesh(new THREE.CylinderGeometry(0.018, 0.018, 0.14, 6), darkMetal);
                post.position.set(rx, 1.81, rz);
                rackGroup.add(post);
            }
        });
        const crossGeo = new THREE.CylinderGeometry(0.018, 0.018, 1.16, 6);
        crossGeo.rotateZ(Math.PI / 2);
        [-1.7, -0.8, 0.1, 1.0, 1.32].forEach((cz) => {
            const bar = new THREE.Mesh(crossGeo, chromeMat);
            bar.position.set(0, 1.86, cz);
            rackGroup.add(bar);
        });
        chassis.add(rackGroup);

        // Front windshield (wide & slightly angled)
        const windshield = new THREE.Mesh(new THREE.BoxGeometry(1.36, 0.56, 0.06), glassMat);
        windshield.position.set(0, 1.30, 2.14);
        windshield.rotation.x = -0.10;
        chassis.add(windshield);

        // Front destination board ("GANTABYA · KATHMANDU")
        const boardCanvas = document.createElement('canvas');
        boardCanvas.width = 256;
        boardCanvas.height = 48;
        const bctx = boardCanvas.getContext('2d');
        bctx.fillStyle = '#0f2d22';
        bctx.fillRect(0, 0, 256, 48);
        bctx.strokeStyle = '#38bdf8';
        bctx.lineWidth = 4;
        bctx.strokeRect(3, 3, 250, 42);
        bctx.fillStyle = '#fef08a';
        bctx.font = 'bold 21px sans-serif';
        bctx.textAlign = 'center';
        bctx.textBaseline = 'middle';
        bctx.fillText('GANTABYA YATAYAT', 128, 25);
        const boardTex = new THREE.CanvasTexture(boardCanvas);
        boardTex.colorSpace = THREE.SRGBColorSpace;
        const boardMat = new THREE.MeshStandardMaterial({
            map: boardTex,
            emissive: 0x3b3210,
            emissiveIntensity: 0.45,
            roughness: 0.35,
        });
        const destBoard = new THREE.Mesh(new THREE.BoxGeometry(1.16, 0.17, 0.05), boardMat);
        destBoard.position.set(0, 1.63, 2.13);
        chassis.add(destBoard);

        // Side passenger windows (5 panes per side)
        for (let wz = -1.55; wz <= 1.35; wz += 0.72) {
            const pane = new THREE.Mesh(new THREE.BoxGeometry(1.505, 0.46, 0.58), glassMat);
            pane.position.set(0, 1.34, wz);
            chassis.add(pane);
        }
        // Rear window
        const rearWin = new THREE.Mesh(new THREE.BoxGeometry(1.22, 0.44, 0.06), glassMat);
        rearWin.position.set(0, 1.36, -2.16);
        chassis.add(rearWin);

        // Front grille & bumpers
        const grille = new THREE.Mesh(new THREE.BoxGeometry(0.92, 0.24, 0.06), darkMetal);
        grille.position.set(0, 0.68, 2.19);
        chassis.add(grille);

        const frontBumper = new THREE.Mesh(new THREE.BoxGeometry(1.58, 0.16, 0.18), darkMetal);
        frontBumper.position.set(0, 0.36, 2.22);
        chassis.add(frontBumper);

        const rearBumper = new THREE.Mesh(new THREE.BoxGeometry(1.56, 0.15, 0.14), darkMetal);
        rearBumper.position.set(0, 0.36, -2.21);
        chassis.add(rearBumper);

        // Side mirrors
        [-0.84, 0.84].forEach((mx) => {
            const arm = new THREE.Mesh(new THREE.BoxGeometry(0.18, 0.03, 0.03), darkMetal);
            arm.position.set(mx * 0.94, 1.32, 2.02);
            chassis.add(arm);
            const mirror = new THREE.Mesh(new THREE.BoxGeometry(0.06, 0.24, 0.11), darkMetal);
            mirror.position.set(mx, 1.24, 2.04);
            chassis.add(mirror);
        });

        // Headlights (with controllable emissive intensity for flash on click)
        const headlightMat = new THREE.MeshStandardMaterial({
            color: 0xfff8dc,
            emissive: 0xffe9a3,
            emissiveIntensity: 0.9,
            roughness: 0.2,
        });
        [-0.54, 0.54].forEach((hx) => {
            const hl = new THREE.Mesh(new THREE.BoxGeometry(0.22, 0.13, 0.06), headlightMat);
            hl.position.set(hx, 0.60, 2.19);
            chassis.add(hl);
        });

        // Soft headlight glow cones
        const beamMat = new THREE.MeshBasicMaterial({
            color: 0xfff6d1,
            transparent: true,
            opacity: 0.08,
            depthWrite: false,
            side: THREE.DoubleSide,
        });
        const beamGeo = new THREE.ConeGeometry(0.55, 2.6, 12, 1, true);
        beamGeo.rotateX(-Math.PI / 2);
        [-0.54, 0.54].forEach((hx) => {
            const beam = new THREE.Mesh(beamGeo, beamMat);
            beam.position.set(hx, 0.56, 3.45);
            chassis.add(beam);
        });

        // Blinking turn-signal indicators (left & right, front & rear)
        const indLeftMat = new THREE.MeshStandardMaterial({
            color: 0xf59e0b,
            emissive: 0xff8c00,
            emissiveIntensity: 0.15,
            roughness: 0.3,
        });
        const indRightMat = new THREE.MeshStandardMaterial({
            color: 0xf59e0b,
            emissive: 0xff8c00,
            emissiveIntensity: 0.15,
            roughness: 0.3,
        });
        const indGeo = new THREE.BoxGeometry(0.11, 0.09, 0.06);
        const fL = new THREE.Mesh(indGeo, indLeftMat);  fL.position.set( 0.68, 0.60, 2.19); chassis.add(fL);
        const rL = new THREE.Mesh(indGeo, indLeftMat);  rL.position.set( 0.66, 0.58, -2.20); chassis.add(rL);
        const fR = new THREE.Mesh(indGeo, indRightMat); fR.position.set(-0.68, 0.60, 2.19); chassis.add(fR);
        const rR = new THREE.Mesh(indGeo, indRightMat); rR.position.set(-0.66, 0.58, -2.20); chassis.add(rR);

        // Rear red taillights
        const tailMat = new THREE.MeshStandardMaterial({
            color: 0xdc2626,
            emissive: 0xef4444,
            emissiveIntensity: 0.65,
            roughness: 0.3,
        });
        [-0.50, 0.50].forEach((tx) => {
            const tl = new THREE.Mesh(new THREE.BoxGeometry(0.20, 0.11, 0.06), tailMat);
            tl.position.set(tx, 0.58, -2.20);
            chassis.add(tl);
        });

        // 4 Rotating Wheels (front 2 inside steer pivots)
        const wheelRadius = 0.34;
        const tireGeo = new THREE.CylinderGeometry(wheelRadius, wheelRadius, 0.24, 18);
        tireGeo.rotateZ(Math.PI / 2);
        const rimGeo = new THREE.CylinderGeometry(0.19, 0.19, 0.255, 12);
        rimGeo.rotateZ(Math.PI / 2);
        const spokeGeo = new THREE.BoxGeometry(0.27, 0.05, 0.30);

        const wheelsSpin = [];
        const frontPivots = [];

        function makeWheel(x, z, isFront) {
            const pivot = new THREE.Group();
            pivot.position.set(x, wheelRadius, z);

            const spinGroup = new THREE.Group();
            const tire = new THREE.Mesh(tireGeo, tireMat);
            tire.castShadow = !isMobile;
            spinGroup.add(tire);
            spinGroup.add(new THREE.Mesh(rimGeo, chromeMat));
            spinGroup.add(new THREE.Mesh(spokeGeo, darkMetal));
            const spoke2 = new THREE.Mesh(spokeGeo, darkMetal);
            spoke2.rotation.x = Math.PI / 2;
            spinGroup.add(spoke2);

            pivot.add(spinGroup);
            busRoot.add(pivot);
            wheelsSpin.push(spinGroup);
            if (isFront) frontPivots.push(pivot);
        }

        makeWheel(-0.76,  1.32, true);
        makeWheel( 0.76,  1.32, true);
        makeWheel(-0.76, -1.28, false);
        makeWheel( 0.76, -1.28, false);

        return {
            root: busRoot,
            chassis,
            wheelsSpin,
            frontPivots,
            wheelRadius,
            headlightMat,
            beamMat,
            indLeftMat,
            indRightMat,
        };
    }

    const bus = buildNepaliBus();
    scene.add(bus.root);

    // ------------------------------------------------------------------
    // 5. Mouse-Reactive Camera & Bus Interaction State
    // ------------------------------------------------------------------
    const mouseTarget = { x: 0, y: 0 };
    const mouseSmooth = { x: 0, y: 0 };
    let lastMouseMoveAt = 0;
    let isPointerInside = false;

    function onPointerMove(ev) {
        const rect = heroEl.getBoundingClientRect();
        if (rect.width <= 0 || rect.height <= 0) return;
        const nx = ((ev.clientX - rect.left) / rect.width) * 2 - 1;
        const ny = ((ev.clientY - rect.top) / rect.height) * 2 - 1;
        mouseTarget.x = THREE.MathUtils.clamp(nx, -1, 1);
        mouseTarget.y = THREE.MathUtils.clamp(ny, -1, 1);
        lastMouseMoveAt = performance.now();
        isPointerInside = true;
    }

    function onPointerLeave() {
        isPointerInside = false;
        mouseTarget.x = 0;
        mouseTarget.y = 0;
    }

    function onTouchMove(ev) {
        if (!ev.touches || !ev.touches.length) return;
        const rect = heroEl.getBoundingClientRect();
        const t = ev.touches[0];
        mouseTarget.x = THREE.MathUtils.clamp(((t.clientX - rect.left) / rect.width) * 2 - 1, -1, 1) * 0.5;
        mouseTarget.y = THREE.MathUtils.clamp(((t.clientY - rect.top) / rect.height) * 2 - 1, -1, 1) * 0.4;
        lastMouseMoveAt = performance.now();
        isPointerInside = true;
    }

    // Optional interactive click on bus: brief headlight flash + short polite Nepali bus horn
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
                gain.gain.exponentialRampToValueAtTime(0.055, now + 0.03);
                gain.gain.exponentialRampToValueAtTime(0.0001, now + 0.28);
                osc.connect(gain);
                gain.connect(audioCtx.destination);
                osc.start(now);
                osc.stop(now + 0.30);
            });
        } catch (_) {}
    }

    function onHeroClick(ev) {
        // Never interfere with navbar, CTA buttons, links, inputs, or search form
        if (ev.target && ev.target.closest('a, button, input, select, textarea, form, .gg-search-card, .gg-cta-row')) {
            return;
        }
        const rect = heroEl.getBoundingClientRect();
        clickNdc.x = ((ev.clientX - rect.left) / rect.width) * 2 - 1;
        clickNdc.y = -((ev.clientY - rect.top) / rect.height) * 2 + 1;
        raycaster.setFromCamera(clickNdc, camera);
        const hits = raycaster.intersectObject(bus.root, true);
        if (hits.length > 0) {
            flashUntil = performance.now() + 450;
            playPoliteHorn();
        }
    }

    heroEl.addEventListener('pointermove', onPointerMove, { passive: true });
    heroEl.addEventListener('pointerleave', onPointerLeave, { passive: true });
    heroEl.addEventListener('touchmove', onTouchMove, { passive: true });
    heroEl.addEventListener('click', onHeroClick);

    // ------------------------------------------------------------------
    // 6. Delta-Time Animation Loop
    // ------------------------------------------------------------------
    const roadLength = roadCurve.getLength();
    let progress = 0.08; // Start nicely visible on the front valley sweep
    let elapsed = 0;
    let animId = 0;
    let isPaused = false;
    let lastTime = performance.now();

    const upVec = new THREE.Vector3(0, 1, 0);
    const tmpRight = new THREE.Vector3();
    const tmpTargetPos = new THREE.Vector3();
    const tmpLookTarget = new THREE.Vector3();
    const smoothLook = baseLookAt.clone();
    let smoothTilt = 0;
    let smoothLaneOffset = 0;

    function animate(now) {
        animId = requestAnimationFrame(animate);
        if (isPaused) return;

        const dt = Math.min((now - lastTime) / 1000, 0.05);
        lastTime = now;
        elapsed += dt;

        // Gradually return camera to neutral when mouse stops moving (> 2.4s idle)
        if (!isPointerInside || (now - lastMouseMoveAt > 2400)) {
            mouseTarget.x *= Math.exp(-1.2 * dt);
            mouseTarget.y *= Math.exp(-1.2 * dt);
        }

        // Smooth damping on mouse coordinates
        const damp = 1 - Math.exp(-3.6 * dt);
        mouseSmooth.x += (mouseTarget.x - mouseSmooth.x) * damp;
        mouseSmooth.y += (mouseTarget.y - mouseSmooth.y) * damp;

        // Compute curvature ahead for natural speed modulation & indicator blinking
        const uCur = progress % 1;
        const uAhead = (progress + 0.028) % 1;
        const tanCur = roadCurve.getTangentAt(uCur).normalize();
        const tanAhead = roadCurve.getTangentAt(uAhead).normalize();
        const turnCrossY = tanCur.z * tanAhead.x - tanCur.x * tanAhead.z; // + left, - right
        const curvature = Math.abs(turnCrossY);

        // Smooth acceleration on straights, gentle slowdown on tight curves
        const speedUnitsPerSec = THREE.MathUtils.lerp(6.4, 4.3, THREE.MathUtils.clamp(curvature * 5.5, 0, 1));
        const ds = speedUnitsPerSec * dt;
        progress = (progress + ds / roadLength) % 1;

        // Position bus strictly on the curved road + subtle lane-bounded mouse steering influence
        const pos = roadCurve.getPointAt(progress);
        const tan = roadCurve.getTangentAt(progress).normalize();
        tmpRight.crossVectors(tan, upVec).normalize();

        const desiredLaneOffset = THREE.MathUtils.clamp(mouseSmooth.x * 0.24, -0.26, 0.26);
        smoothLaneOffset += (desiredLaneOffset - smoothLaneOffset) * (1 - Math.exp(-4.0 * dt));

        bus.root.position.copy(pos).addScaledVector(tmpRight, smoothLaneOffset);
        tmpLookTarget.copy(bus.root.position).add(tan);
        bus.root.lookAt(tmpLookTarget);

        // Wheel rotation proportional to distance traveled
        const dAngle = ds / bus.wheelRadius;
        for (let i = 0; i < bus.wheelsSpin.length; i++) {
            bus.wheelsSpin[i].rotation.x += dAngle;
        }

        // Front wheel steering (road curve + subtle mouse steering influence)
        const steerAngle = THREE.MathUtils.clamp(turnCrossY * 2.1 - mouseSmooth.x * 0.14, -0.42, 0.42);
        for (let i = 0; i < bus.frontPivots.length; i++) {
            bus.frontPivots[i].rotation.y = steerAngle;
        }

        // Subtle suspension bounce & body roll tilt into turns
        const bounce = Math.sin(elapsed * 9.5) * 0.018 + Math.sin(elapsed * 4.2) * 0.012;
        bus.chassis.position.y = bounce;
        const targetTilt = THREE.MathUtils.clamp(-turnCrossY * 0.36 + mouseSmooth.x * 0.03, -0.09, 0.09);
        smoothTilt += (targetTilt - smoothTilt) * (1 - Math.exp(-6.0 * dt));
        bus.chassis.rotation.z = smoothTilt;

        // Turn-signal indicator blinking on bends
        const blinkOn = Math.sin(elapsed * 11) > 0;
        const turningLeft = turnCrossY > 0.045;
        const turningRight = turnCrossY < -0.045;
        bus.indLeftMat.emissiveIntensity = (turningLeft && blinkOn) ? 2.4 : 0.12;
        bus.indRightMat.emissiveIntensity = (turningRight && blinkOn) ? 2.4 : 0.12;

        // Headlight flash feedback if user clicked the bus
        const isFlashing = now < flashUntil;
        bus.headlightMat.emissiveIntensity = isFlashing ? 3.2 : 0.9;
        bus.beamMat.opacity = isFlashing ? 0.22 : 0.08;

        // Gentle cloud drift
        cloudGroup.children.forEach((c) => {
            c.position.x += c.userData.speed * dt;
            if (c.position.x > 46) c.position.x = -46;
        });

        // Mouse-reactive camera with natural depth parallax
        const parallaxX = isMobile ? 1.1 : (isTablet ? 2.1 : 3.4);
        const parallaxY = isMobile ? 0.5 : (isTablet ? 0.9 : 1.45);
        tmpTargetPos.set(
            baseCamPos.x + mouseSmooth.x * parallaxX,
            baseCamPos.y - mouseSmooth.y * parallaxY,
            baseCamPos.z + Math.abs(mouseSmooth.x) * 0.55
        );
        camera.position.lerp(tmpTargetPos, 1 - Math.exp(-4.2 * dt));

        // Subtle lookAt shift that gently tracks bus presence without jerking
        smoothLook.set(
            baseLookAt.x + mouseSmooth.x * 1.4 + bus.root.position.x * 0.06,
            baseLookAt.y - mouseSmooth.y * 0.65,
            baseLookAt.z
        );
        camera.lookAt(smoothLook);

        renderer.render(scene, camera);
    }

    animId = requestAnimationFrame(animate);

    // ------------------------------------------------------------------
    // 7. Resize, Visibility Pause & Cleanup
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
        document.removeEventListener('visibilitychange', onVisibilityChange);
        heroEl.removeEventListener('pointermove', onPointerMove);
        heroEl.removeEventListener('pointerleave', onPointerLeave);
        heroEl.removeEventListener('touchmove', onTouchMove);
        heroEl.removeEventListener('click', onHeroClick);
        renderer.dispose();
    });
})();
