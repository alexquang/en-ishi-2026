/**
 * Avatar Manager & Stylized oncyber.io Avatar for Vma plus Station (PlayCanvas)
 * - Keeps the default rigged PlayCanvas 3D actors (Robot / Female / Male) enabled by default
 *   with a crisp floating name tag pill above the head.
 * - Includes "Oncyber Pink" as a 4th selectable avatar mode when clicking the HUD Avatar button,
 *   with rounded capsule proportions, white JPG tee sleeves, and non-mirrored name tag.
 */
(function () {
    "use strict";

    var PINK_HEX = "#ff1468";
    var NAVY_HEX = "#131b2e";
    var SHOE_HEX = "#1c1c22";

    // Cycle: 0,1,2 = built-in PlayCanvas rigged avatars; 3 = Oncyber Pink
    var avatarModeIndex = 0;

    function createColor(hex) {
        var c = new pc.Color();
        c.fromString(hex);
        return c;
    }

    function createMat(opts) {
        var m = new pc.StandardMaterial();
        if (opts.diffuse) m.diffuse = createColor(opts.diffuse);
        if (opts.emissive) m.emissive = createColor(opts.emissive);
        if (typeof opts.emissiveIntensity === "number") {
            m.emissiveIntensity = opts.emissiveIntensity;
        }
        if (typeof opts.gloss === "number") m.gloss = opts.gloss;
        if (typeof opts.metalness === "number") m.metalness = opts.metalness;
        if (opts.diffuseMap) m.diffuseMap = opts.diffuseMap;
        if (opts.emissiveMap) m.emissiveMap = opts.emissiveMap;
        if (opts.opacityMap) {
            m.opacityMap = opts.opacityMap;
            m.blendType = pc.BLEND_NORMAL;
        }
        if (typeof opts.alphaTest === "number") m.alphaTest = opts.alphaTest;
        if (typeof opts.cull === "number") m.cull = opts.cull;
        m.update();
        return m;
    }

    function makeCanvasTexture(app, width, height, drawFn) {
        var canvas = document.createElement("canvas");
        canvas.width = width;
        canvas.height = height;
        var ctx = canvas.getContext("2d");
        drawFn(ctx, width, height);
        var tex = new pc.Texture(app.graphicsDevice, {
            width: width,
            height: height,
            format: pc.PIXELFORMAT_R8_G8_B8_A8,
            mipmaps: true
        });
        tex.setSource(canvas);
        return tex;
    }

    function createGlassesTexture(app) {
        return makeCanvasTexture(app, 256, 128, function (ctx, w, h) {
            ctx.fillStyle = "#0b0b0e";
            ctx.fillRect(0, 0, w, h);

            ctx.strokeStyle = "#27272a";
            ctx.lineWidth = 6;
            ctx.strokeRect(3, 3, w - 6, h - 6);

            ctx.strokeStyle = "#ffffff";
            ctx.lineWidth = 14;
            ctx.lineCap = "round";

            var centers = [68, 188];
            var cy = 64;
            var r = 20;
            centers.forEach(function (cx) {
                ctx.beginPath();
                ctx.moveTo(cx - r, cy - r);
                ctx.lineTo(cx + r, cy + r);
                ctx.moveTo(cx + r, cy - r);
                ctx.lineTo(cx - r, cy + r);
                ctx.stroke();
            });
        });
    }

    function createShirtTexture(app) {
        return makeCanvasTexture(app, 512, 512, function (ctx, w, h) {
            ctx.fillStyle = "#f4f6fb";
            ctx.fillRect(0, 0, w, h);

            var grad = ctx.createLinearGradient(0, 0, w, h);
            grad.addColorStop(0, "rgba(59, 130, 246, 0.14)");
            grad.addColorStop(0.5, "rgba(255, 255, 255, 0)");
            grad.addColorStop(1, "rgba(59, 130, 246, 0.14)");
            ctx.fillStyle = grad;
            ctx.fillRect(0, 0, w, h);

            var fx = 166;
            var fy = 150;
            var fw = 180;
            var fh = 210;

            ctx.strokeStyle = "#2563eb";
            ctx.lineWidth = 14;
            ctx.lineJoin = "round";
            ctx.beginPath();
            ctx.moveTo(fx, fy);
            ctx.lineTo(fx + fw - 44, fy);
            ctx.lineTo(fx + fw, fy + 44);
            ctx.lineTo(fx + fw, fy + fh);
            ctx.lineTo(fx, fy + fh);
            ctx.closePath();
            ctx.stroke();

            ctx.fillStyle = "#2563eb";
            ctx.fillRect(fx + 14, fy + 86, fw - 28, 62);

            ctx.fillStyle = "#ffffff";
            ctx.font = "bold 44px Inter, Arial, sans-serif";
            ctx.textAlign = "center";
            ctx.textBaseline = "middle";
            ctx.fillText("JPG", w / 2, fy + 118);

            ctx.strokeStyle = "#ec4899";
            ctx.lineWidth = 6;
            ctx.beginPath();
            ctx.moveTo(fx + 22, fy + 56);
            ctx.lineTo(fx + 62, fy + 42);
            ctx.lineTo(fx + 98, fy + 64);
            ctx.lineTo(fx + 140, fy + 44);
            ctx.stroke();

            ctx.beginPath();
            ctx.moveTo(fx + 28, fy + 178);
            ctx.lineTo(fx + 74, fy + 162);
            ctx.lineTo(fx + 114, fy + 186);
            ctx.lineTo(fx + 154, fy + 168);
            ctx.stroke();
        });
    }

    function createSockTexture(app) {
        return makeCanvasTexture(app, 128, 256, function (ctx, w, h) {
            ctx.fillStyle = "#f1f5f9";
            ctx.fillRect(0, 0, w, h);

            ctx.fillStyle = "#2563eb";
            ctx.fillRect(0, 34, w, 16);
            ctx.fillRect(0, 64, w, 16);
        });
    }

    function createNameTagTexture(app, label) {
        return makeCanvasTexture(app, 512, 128, function (ctx, w, h) {
            ctx.clearRect(0, 0, w, h);

            var padX = 36;
            var padY = 20;
            var rw = w - padX * 2;
            var rh = h - padY * 2;
            var r = rh / 2;

            ctx.fillStyle = "rgba(18, 18, 24, 0.86)";
            ctx.beginPath();
            ctx.moveTo(padX + r, padY);
            ctx.lineTo(padX + rw - r, padY);
            ctx.arcTo(padX + rw, padY, padX + rw, padY + r, r);
            ctx.lineTo(padX + rw, padY + rh - r);
            ctx.arcTo(padX + rw, padY + rh, padX + rw - r, padY + rh, r);
            ctx.lineTo(padX + r, padY + rh);
            ctx.arcTo(padX, padY + rh, padX, padY + rh - r, r);
            ctx.lineTo(padX, padY + r);
            ctx.arcTo(padX, padY, padX + r, padY, r);
            ctx.closePath();
            ctx.fill();

            ctx.strokeStyle = "rgba(255, 255, 255, 0.28)";
            ctx.lineWidth = 4;
            ctx.stroke();

            ctx.fillStyle = PINK_HEX;
            ctx.beginPath();
            ctx.arc(padX + 46, h / 2, 18, 0, Math.PI * 2);
            ctx.fill();

            ctx.fillStyle = "#ffffff";
            ctx.font = "600 38px Inter, Arial, sans-serif";
            ctx.textAlign = "left";
            ctx.textBaseline = "middle";
            ctx.fillText((label || "Avatar").slice(0, 14), padX + 82, h / 2 + 2);
        });
    }

    function makePart(name, type, pos, scale, mat, rot) {
        var e = new pc.Entity(name);
        e.addComponent("render", {
            type: type,
            material: mat,
            castShadows: true,
            receiveShadows: true
        });
        e.setLocalPosition(pos[0], pos[1], pos[2]);
        e.setLocalScale(scale[0], scale[1], scale[2]);
        if (rot) e.setLocalEulerAngles(rot[0], rot[1], rot[2]);
        return e;
    }

    function setDefaultMeshesVisible(rootEntity, visible) {
        var renders = rootEntity.findComponents("render");
        renders.forEach(function (r) {
            if (r.entity && r.entity.name && r.entity.name.indexOf("OC_") === 0) return;
            r.enabled = visible;
        });
        var models = rootEntity.findComponents("model");
        models.forEach(function (m) {
            if (m.entity && m.entity.name && m.entity.name.indexOf("OC_") === 0) return;
            m.enabled = visible;
        });
    }

    function attachNameTag(app, parentEntity, yOffset) {
        var oldTag = parentEntity.findByName("OC_FloatingNameTag");
        if (oldTag) oldTag.destroy();

        var tagTex = createNameTagTexture(app, window.OC_AVATAR_NAME || "Avatar");
        var tagMat = createMat({
            diffuse: "#ffffff",
            diffuseMap: tagTex,
            emissive: "#ffffff",
            emissiveMap: tagTex,
            emissiveIntensity: 0.9,
            opacityMap: tagTex,
            alphaTest: 0.1,
            cull: pc.CULLFACE_NONE
        });

        // Negative X scale (-0.75) corrects horizontal mirroring after lookAt() + rotateLocal(90,0,0)
        var nameTag = makePart("OC_FloatingNameTag", "plane", [0, yOffset, 0], [-0.75, 1, 0.19], tagMat, [90, 0, 0]);
        nameTag.render.castShadows = false;
        nameTag.render.receiveShadows = false;
        parentEntity.addChild(nameTag);

        var onTagUpdate = function () {
            if (!nameTag || nameTag._destroyed || !parentEntity || parentEntity._destroyed) {
                app.off("update", onTagUpdate);
                return;
            }
            if (window.globalPlayerCamera) {
                var camPos = window.globalPlayerCamera.getPosition();
                var camDist = camPos.distance(parentEntity.getPosition());
                nameTag.enabled = camDist > 0.65;
                nameTag.lookAt(camPos);
                nameTag.rotateLocal(90, 0, 0);
            }
        };
        app.on("update", onTagUpdate);
    }

    function buildOncyberRig(app, targetEntity) {
        var existing = targetEntity.findByName("OncyberAvatarRoot");
        if (existing) existing.destroy();

        setDefaultMeshesVisible(targetEntity, false);

        var pinkMat = createMat({
            diffuse: PINK_HEX,
            emissive: PINK_HEX,
            emissiveIntensity: 0.12,
            gloss: 0.45
        });
        var spikeMat = createMat({
            diffuse: PINK_HEX,
            emissive: "#ff2e7e",
            emissiveIntensity: 0.35,
            gloss: 0.3
        });
        var navyMat = createMat({ diffuse: NAVY_HEX, gloss: 0.25 });
        var shoeMat = createMat({ diffuse: SHOE_HEX, gloss: 0.35 });
        var frameMat = createMat({ diffuse: "#09090b", gloss: 0.7 });
        var whiteTeeMat = createMat({ diffuse: "#f4f6fb", gloss: 0.2 });
        var collarMat = createMat({ diffuse: "#2563eb", gloss: 0.2 });

        var glassesMat = createMat({
            diffuse: "#ffffff",
            diffuseMap: createGlassesTexture(app),
            emissive: "#ffffff",
            emissiveMap: createGlassesTexture(app),
            emissiveIntensity: 0.25,
            gloss: 0.8
        });

        var shirtMat = createMat({
            diffuse: "#ffffff",
            diffuseMap: createShirtTexture(app),
            gloss: 0.2
        });

        var sockMat = createMat({
            diffuse: "#ffffff",
            diffuseMap: createSockTexture(app),
            gloss: 0.2
        });

        var root = new pc.Entity("OncyberAvatarRoot");
        root.setLocalPosition(0, 0, 0);

        // Rounded capsule torso (white JPG t-shirt)
        var torso = makePart("OC_Torso", "capsule", [0, 1.04, 0], [0.42, 0.34, 0.28], shirtMat);
        root.addChild(torso);

        // Blue collar
        var collar = makePart("OC_Collar", "cylinder", [0, 1.32, 0], [0.15, 0.05, 0.15], collarMat);
        root.addChild(collar);

        // Head
        var headGroup = new pc.Entity("OC_HeadGroup");
        headGroup.setLocalPosition(0, 1.56, 0);
        root.addChild(headGroup);

        var head = makePart("OC_Head", "sphere", [0, 0, 0], [0.38, 0.38, 0.38], pinkMat);
        headGroup.addChild(head);

        // Spiky magenta halo around head
        for (var i = 0; i < 9; i++) {
            var angle = (-72 + i * 18) * (Math.PI / 180);
            var dist = 0.245;
            var sx = Math.sin(angle) * dist;
            var sy = Math.cos(angle) * dist;
            var degZ = -(-72 + i * 18);
            var spike = makePart(
                "OC_Spike_" + i,
                "cone",
                [sx, sy, 0],
                [0.04, 0.085, 0.04],
                spikeMat,
                [0, 0, degZ]
            );
            headGroup.addChild(spike);
        }

        // Sunglasses
        var glassesFront = makePart("OC_GlassesFront", "box", [0, 0.01, -0.185], [0.32, 0.12, 0.04], glassesMat);
        headGroup.addChild(glassesFront);
        headGroup.addChild(makePart("OC_GlassArmL", "box", [-0.165, 0.03, -0.07], [0.024, 0.024, 0.22], frameMat, [-8, 0, 0]));
        headGroup.addChild(makePart("OC_GlassArmR", "box", [0.165, 0.03, -0.07], [0.024, 0.024, 0.22], frameMat, [-8, 0, 0]));

        // Natural angled arms with white tee sleeves
        var leftArmPivot = new pc.Entity("OC_LeftArmPivot");
        leftArmPivot.setLocalPosition(-0.25, 1.24, 0);
        root.addChild(leftArmPivot);
        leftArmPivot.addChild(makePart("OC_SleeveL", "capsule", [0, -0.05, 0], [0.13, 0.11, 0.13], whiteTeeMat));
        leftArmPivot.addChild(makePart("OC_ArmL", "capsule", [0, -0.28, 0], [0.065, 0.25, 0.065], pinkMat));
        leftArmPivot.addChild(makePart("OC_HandL", "sphere", [0, -0.51, 0], [0.08, 0.09, 0.08], pinkMat));

        var rightArmPivot = new pc.Entity("OC_RightArmPivot");
        rightArmPivot.setLocalPosition(0.25, 1.24, 0);
        root.addChild(rightArmPivot);
        rightArmPivot.addChild(makePart("OC_SleeveR", "capsule", [0, -0.05, 0], [0.13, 0.11, 0.13], whiteTeeMat));
        rightArmPivot.addChild(makePart("OC_ArmR", "capsule", [0, -0.28, 0], [0.065, 0.25, 0.065], pinkMat));
        rightArmPivot.addChild(makePart("OC_HandR", "sphere", [0, -0.51, 0], [0.08, 0.09, 0.08], pinkMat));

        // Shorts waist
        root.addChild(makePart("OC_Waist", "capsule", [0, 0.76, 0], [0.38, 0.14, 0.25], navyMat));

        // Legs
        var leftLegPivot = new pc.Entity("OC_LeftLegPivot");
        leftLegPivot.setLocalPosition(-0.10, 0.70, 0);
        root.addChild(leftLegPivot);
        leftLegPivot.addChild(makePart("OC_ShortL", "cylinder", [0, -0.09, 0], [0.15, 0.20, 0.15], navyMat));
        leftLegPivot.addChild(makePart("OC_ThighL", "cylinder", [0, -0.27, 0], [0.072, 0.22, 0.072], pinkMat));
        leftLegPivot.addChild(makePart("OC_SockL", "cylinder", [0, -0.49, 0], [0.082, 0.26, 0.082], sockMat));
        leftLegPivot.addChild(makePart("OC_ShoeL", "box", [0, -0.65, -0.03], [0.11, 0.09, 0.20], shoeMat));

        var rightLegPivot = new pc.Entity("OC_RightLegPivot");
        rightLegPivot.setLocalPosition(0.10, 0.70, 0);
        root.addChild(rightLegPivot);
        rightLegPivot.addChild(makePart("OC_ShortR", "cylinder", [0, -0.09, 0], [0.15, 0.20, 0.15], navyMat));
        rightLegPivot.addChild(makePart("OC_ThighR", "cylinder", [0, -0.27, 0], [0.072, 0.22, 0.072], pinkMat));
        rightLegPivot.addChild(makePart("OC_SockR", "cylinder", [0, -0.49, 0], [0.082, 0.26, 0.082], sockMat));
        rightLegPivot.addChild(makePart("OC_ShoeR", "box", [0, -0.65, -0.03], [0.11, 0.09, 0.20], shoeMat));

        targetEntity.addChild(root);
        attachNameTag(app, targetEntity, 1.98);

        var walkPhase = 0;
        var lastPos = targetEntity.getPosition().clone();

        var onUpdate = function (dt) {
            if (!root || root._destroyed || !targetEntity || targetEntity._destroyed) {
                app.off("update", onUpdate);
                return;
            }

            var curPos = targetEntity.getPosition();
            var dx = curPos.x - lastPos.x;
            var dz = curPos.z - lastPos.z;
            var speed = Math.sqrt(dx * dx + dz * dz) / Math.max(dt, 0.001);
            lastPos.copy(curPos);

            var isMoving = speed > 0.15;
            if (isMoving) {
                walkPhase += dt * Math.min(14, 7 + speed * 1.4);
                var swing = Math.sin(walkPhase) * 32;
                leftLegPivot.setLocalEulerAngles(swing, 0, 0);
                rightLegPivot.setLocalEulerAngles(-swing, 0, 0);
                leftArmPivot.setLocalEulerAngles(-swing * 0.75, 0, 10);
                rightArmPivot.setLocalEulerAngles(swing * 0.75, 0, -10);
                headGroup.setLocalPosition(0, 1.56 + Math.abs(Math.sin(walkPhase)) * 0.025, 0);
            } else {
                walkPhase += dt * 2.2;
                leftLegPivot.setLocalEulerAngles(0, 0, 0);
                rightLegPivot.setLocalEulerAngles(0, 0, 0);
                leftArmPivot.setLocalEulerAngles(Math.sin(walkPhase) * 2, 0, 11);
                rightArmPivot.setLocalEulerAngles(-Math.sin(walkPhase) * 2, 0, -11);
                headGroup.setLocalPosition(0, 1.56 + Math.sin(walkPhase) * 0.012, 0);
            }

            if (window.globalPlayerCamera) {
                var camPos = window.globalPlayerCamera.getPosition();
                var camDist = camPos.distance(curPos);
                root.enabled = camDist > 0.65;
            }
        };

        app.on("update", onUpdate);
    }

    function applyAvatarStyle() {
        var app = typeof pc !== "undefined" && pc.Application ? pc.Application.getApplication() : null;
        if (!app) return;

        var cmEntity = app.root.findByName("CharactersManager");
        var target = null;
        if (cmEntity && cmEntity.script && cmEntity.script.characterManager) {
            target = cmEntity.script.characterManager.currentCharacterEntity;
        }
        if (!target) {
            var found = app.root.findByTag("localPlayer");
            if (found && found.length > 0) target = found[0];
        }
        if (!target) return;

        if (avatarModeIndex === 3) {
            buildOncyberRig(app, target);
        } else {
            var existing = target.findByName("OncyberAvatarRoot");
            if (existing) existing.destroy();
            setDefaultMeshesVisible(target, true);
            attachNameTag(app, target, 2.05);
        }
    }

    function initHook() {
        var app = typeof pc !== "undefined" && pc.Application ? pc.Application.getApplication() : null;
        if (!app) {
            setTimeout(initHook, 150);
            return;
        }

        app.on("SceneManager:sceneChangeComplete", function () {
            setTimeout(applyAvatarStyle, 140);
        });
        app.on("CharacterManager:SwapCharacter", function () {
            avatarModeIndex = (avatarModeIndex + 1) % 4;
            setTimeout(applyAvatarStyle, 220);
        });

        setTimeout(applyAvatarStyle, 450);
    }

    initHook();
})();
