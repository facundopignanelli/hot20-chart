(function () {
  function initBooklet(booklet) {
    const rawTracks = booklet.dataset.tracks;
    if (!rawTracks) return;
    let TRACKS = [];
    try {
      TRACKS = JSON.parse(rawTracks);
    } catch (e) {
      return;
    }
    if (!TRACKS.length) return;

    let currentIndex = 0;
    let isPlaying = false;
    let ytPlayer = null;
    let progressTimer = null;
    let isSeeking = false;
    let userSeeked = false;
    let awaitingStart = false;

    const queueEl = booklet.querySelector(".hot20-queue");
    const mobListToggle = booklet.querySelector("[data-list-toggle]");
    const navPrev = booklet.querySelector('[data-nav="prev"]');
    const navNext = booklet.querySelector('[data-nav="next"]');
    const ctrlPlay = booklet.querySelector('[data-ctrl="play"]');
    const ctrlCurrent = booklet.querySelector('[data-ctrl="current"]');
    const ctrlDuration = booklet.querySelector('[data-ctrl="duration"]');
    const ctrlSeek = booklet.querySelector('[data-ctrl="seek"]');
    const ctrlMute = booklet.querySelector('[data-ctrl="mute"]');
    const ctrlVol = booklet.querySelector('[data-ctrl="vol"]');
    const ctrlYt = booklet.querySelector('[data-ctrl="yt"]');
    const ytHost = booklet.querySelector(".hot20-yt-host");
    const mainEl = booklet.querySelector(".hot20-main");

    if (ytHost && !ytHost.id) {
      ytHost.id = "hot20-yt-" + Math.random().toString(36).slice(2, 9);
    }

    function formatTime(sec) {
      if (!sec || !Number.isFinite(sec) || sec < 0) return "0:00";
      const m = Math.floor(sec / 60);
      const s = Math.floor(sec % 60);
      return `${m}:${String(s).padStart(2, "0")}`;
    }

    function setPlayIcon(playing) {
      ctrlPlay.innerHTML = playing
        ? '<i class="fa-solid fa-pause" aria-hidden="true"></i>'
        : '<i class="fa-solid fa-play" aria-hidden="true"></i>';
    }

    function setMuteIcon(muted) {
      ctrlMute.innerHTML = muted
        ? '<i class="fa-solid fa-volume-xmark" aria-hidden="true"></i>'
        : '<i class="fa-solid fa-volume-high" aria-hidden="true"></i>';
    }

    function syncProgress() {
      if (!ytPlayer || typeof ytPlayer.getDuration !== "function" || isSeeking) return;
      const t = TRACKS[currentIndex];
      if (!t || t.isIntro) return;
      const dur = ytPlayer.getDuration() || 0;
      let cur = ytPlayer.getCurrentTime() || 0;

      if (awaitingStart && !userSeeked && t.start && cur < Math.max(0, t.start - 1)) {
        cur = t.start;
      } else if (awaitingStart && cur >= Math.max(0, (t.start || 0) - 1)) {
        awaitingStart = false;
      }

      if (!isPlaying && !userSeeked && cur === 0 && t.start) {
        cur = t.start;
      }

      ctrlDuration.textContent = formatTime(dur);
      ctrlCurrent.textContent = formatTime(cur);
      if (dur > 0) {
        const pct = Math.min(100, (cur / dur) * 100);
        ctrlSeek.value = String(Math.round(pct * 10));
        ctrlSeek.style.setProperty("--progress", `${pct}%`);
      }
    }

    function startProgressLoop() {
      stopProgressLoop();
      syncProgress();
      progressTimer = setInterval(syncProgress, 250);
    }

    function stopProgressLoop() {
      if (progressTimer) {
        clearInterval(progressTimer);
        progressTimer = null;
      }
    }

    function syncBookletHeight() {
      if (!mainEl) return;
      if (window.innerWidth <= 860) {
        booklet.style.removeProperty("--hot20-booklet-h");
        return;
      }
      booklet.style.removeProperty("--hot20-booklet-h");
      const notes = booklet.querySelectorAll(".hot20-entry-note");
      const mainStyles = getComputedStyle(mainEl);
      const padY = parseFloat(mainStyles.paddingTop) + parseFloat(mainStyles.paddingBottom);
      const gap = parseFloat(mainStyles.rowGap) || 22;

      let maxH = 0;
      notes.forEach((nEl) => {
        const idx = nEl.dataset.index;
        const hEl = booklet.querySelector(`.hot20-entry-head[data-index="${idx}"]`);
        const nWasHidden = nEl.hasAttribute("hidden");
        const hWasHidden = hEl ? hEl.hasAttribute("hidden") : false;
        if (nWasHidden) nEl.removeAttribute("hidden");
        if (hEl && hWasHidden) hEl.removeAttribute("hidden");

        const total = (hEl ? hEl.offsetHeight + gap : 0) + nEl.offsetHeight + padY;
        if (total > maxH) maxH = total;

        if (nWasHidden) nEl.setAttribute("hidden", "");
        if (hEl && hWasHidden) hEl.setAttribute("hidden", "");
      });

      if (maxH > 0) {
        booklet.style.setProperty("--hot20-booklet-h", `${Math.ceil(maxH)}px`);
      }
    }

    syncBookletHeight();
    window.addEventListener("resize", syncBookletHeight);
    if (document.fonts && document.fonts.ready) {
      document.fonts.ready.then(syncBookletHeight);
    }

    if (mobListToggle && queueEl) {
      mobListToggle.addEventListener("click", () => {
        const open = queueEl.classList.toggle("is-open");
        mobListToggle.setAttribute("aria-expanded", String(open));
        mobListToggle.querySelector("span").textContent = open ? "Hide List" : "View List";
      });
    }

    function mountPlayer(track, autoplay) {
      if (!window.YT || !window.YT.Player || !ytHost) return;
      ytPlayer = new YT.Player(ytHost.id, {
        videoId: track.youtube,
        playerVars: {
          autoplay: autoplay ? 1 : 0,
          start: track.start || 0,
          controls: 0,
          playsinline: 1,
          rel: 0,
          iv_load_policy: 3,
        },
        events: {
          onReady: () => {
            syncProgress();
            setMuteIcon(ytPlayer.isMuted());
            if (ctrlVol && typeof ytPlayer.getVolume === "function") {
              const vol = ytPlayer.getVolume();
              ctrlVol.value = String(vol);
              ctrlVol.style.setProperty("--vol", `${vol}%`);
            }
            if (!TRACKS[currentIndex].isIntro) {
              const cur = TRACKS[currentIndex];
              const cfg = { videoId: cur.youtube, startSeconds: cur.start || 0 };
              if (isPlaying) ytPlayer.loadVideoById(cfg);
              else ytPlayer.cueVideoById(cfg);
            }
          },
          onStateChange: (e) => {
            if (e.data === YT.PlayerState.PLAYING) {
              isPlaying = true;
              setPlayIcon(true);
              startProgressLoop();
            } else if (e.data === YT.PlayerState.PAUSED) {
              setPlayIcon(false);
              stopProgressLoop();
              syncProgress();
            } else if (e.data === YT.PlayerState.CUED) {
              setPlayIcon(false);
              stopProgressLoop();
              setTimeout(syncProgress, 200);
            } else if (e.data === YT.PlayerState.ENDED) {
              isPlaying = false;
              setPlayIcon(false);
              stopProgressLoop();
            }
          },
        },
      });
    }

    function selectTrack(index, autoplay = false) {
      if (index < 0 || index >= TRACKS.length) return;
      const wasIntro = Boolean(TRACKS[currentIndex].isIntro);
      currentIndex = index;
      userSeeked = false;
      const t = TRACKS[index];

      if (navPrev) navPrev.disabled = TRACKS[0].isIntro ? index <= 1 : index === 0;
      if (navNext) navNext.disabled = index === TRACKS.length - 1;

      if (ctrlYt) {
        if (t.isIntro) {
          ctrlYt.classList.add("is-disabled");
          ctrlYt.removeAttribute("href");
        } else {
          ctrlYt.classList.remove("is-disabled");
          ctrlYt.href = t.video
            ? `https://www.youtube.com/watch?v=${t.video}`
            : `https://www.youtube.com/watch?v=${t.youtube}${t.start ? "&t=" + t.start + "s" : ""}`;
        }
      }

      booklet.querySelectorAll(".hot20-q-item").forEach((el) => {
        const active = Number(el.dataset.index) === index;
        el.classList.toggle("is-active", active);
        if (active && queueEl) {
          const pad = 8;
          const itemTop = el.offsetTop - queueEl.offsetTop;
          const itemBottom = itemTop + el.offsetHeight;
          if (itemTop - pad < queueEl.scrollTop) {
            queueEl.scrollTop = Math.max(0, itemTop - pad);
          } else if (itemBottom + pad > queueEl.scrollTop + queueEl.clientHeight) {
            queueEl.scrollTop = itemBottom + pad - queueEl.clientHeight;
          }
        }
      });

      booklet.querySelectorAll(".hot20-entry-head, .hot20-entry-note").forEach((el) => {
        const active = Number(el.dataset.index) === index;
        el.classList.toggle("is-active", active);
        if (active) el.removeAttribute("hidden");
        else el.setAttribute("hidden", "");
      });

      if (t.isIntro) {
        isPlaying = false;
        setPlayIcon(false);
        stopProgressLoop();
        if (ytPlayer && typeof ytPlayer.pauseVideo === "function") {
          ytPlayer.pauseVideo();
        }
        return;
      }

      const shouldPlay = autoplay || isPlaying || wasIntro;
      awaitingStart = Boolean(t.start);
      ctrlCurrent.textContent = formatTime(t.start || 0);
      if (!t.start) {
        ctrlSeek.value = "0";
        ctrlSeek.style.setProperty("--progress", "0%");
      }

      const mediaCfg = { videoId: t.youtube, startSeconds: t.start || 0 };
      if (shouldPlay) {
        isPlaying = true;
        if (ytPlayer && typeof ytPlayer.loadVideoById === "function") {
          ytPlayer.loadVideoById(mediaCfg);
        }
      } else if (ytPlayer && typeof ytPlayer.cueVideoById === "function") {
        ytPlayer.cueVideoById(mediaCfg);
      }
    }

    ctrlPlay.addEventListener("click", () => {
      if (TRACKS[currentIndex].isIntro) {
        selectTrack(1, true);
        return;
      }
      if (!ytPlayer || typeof ytPlayer.getPlayerState !== "function") return;
      if (ytPlayer.getPlayerState() === YT.PlayerState.PLAYING) {
        ytPlayer.pauseVideo();
      } else {
        isPlaying = true;
        ytPlayer.playVideo();
      }
    });

    ctrlMute.addEventListener("click", () => {
      if (!ytPlayer || typeof ytPlayer.isMuted !== "function") return;
      if (ytPlayer.isMuted()) {
        ytPlayer.unMute();
        setMuteIcon(false);
        if (ctrlVol) {
          const v = ytPlayer.getVolume();
          ctrlVol.value = String(v);
          ctrlVol.style.setProperty("--vol", `${v}%`);
        }
      } else {
        ytPlayer.mute();
        setMuteIcon(true);
        if (ctrlVol) {
          ctrlVol.value = "0";
          ctrlVol.style.setProperty("--vol", "0%");
        }
      }
    });

    if (ctrlVol) {
      ctrlVol.addEventListener("input", () => {
        const v = Number(ctrlVol.value);
        ctrlVol.style.setProperty("--vol", `${v}%`);
        if (!ytPlayer || typeof ytPlayer.setVolume !== "function") return;
        if (v === 0) {
          ytPlayer.mute();
          setMuteIcon(true);
        } else {
          if (ytPlayer.isMuted()) ytPlayer.unMute();
          ytPlayer.setVolume(v);
          setMuteIcon(false);
        }
      });
    }

    ctrlSeek.addEventListener("input", () => {
      isSeeking = true;
      const pct = Number(ctrlSeek.value) / 10;
      ctrlSeek.style.setProperty("--progress", `${pct}%`);
      if (ytPlayer && typeof ytPlayer.getDuration === "function") {
        const dur = ytPlayer.getDuration() || 0;
        ctrlCurrent.textContent = formatTime((pct / 100) * dur);
      }
    });

    ctrlSeek.addEventListener("change", () => {
      userSeeked = true;
      if (ytPlayer && typeof ytPlayer.getDuration === "function") {
        const dur = ytPlayer.getDuration() || 0;
        const target = (Number(ctrlSeek.value) / 1000) * dur;
        ytPlayer.seekTo(target, true);
      }
      isSeeking = false;
    });

    booklet.querySelectorAll(".hot20-q-item").forEach((btn) => {
      btn.addEventListener("click", () => {
        selectTrack(Number(btn.dataset.index), isPlaying);
        if (queueEl && queueEl.classList.contains("is-open") && mobListToggle) {
          queueEl.classList.remove("is-open");
          mobListToggle.setAttribute("aria-expanded", "false");
          mobListToggle.querySelector("span").textContent = "View List";
        }
      });
    });

    if (navPrev) navPrev.addEventListener("click", () => selectTrack(currentIndex - 1, isPlaying));
    if (navNext) navNext.addEventListener("click", () => selectTrack(currentIndex + 1, isPlaying));

    const startBtn = booklet.querySelector("[data-start-countdown]");
    if (startBtn) {
      startBtn.addEventListener("click", () => selectTrack(1, true));
    }

    return () => {
      if (!ytPlayer) {
        const firstReal = TRACKS.find((t) => !t.isIntro) || TRACKS[0];
        mountPlayer(firstReal, isPlaying);
      }
    };
  }

  const pendingInits = [];
  document.querySelectorAll(".hot20-booklet").forEach((el) => {
    const fn = initBooklet(el);
    if (fn) pendingInits.push(fn);
  });

  if (pendingInits.length) {
    const prevReady = window.onYouTubeIframeAPIReady;
    window.onYouTubeIframeAPIReady = function () {
      if (typeof prevReady === "function") prevReady();
      pendingInits.forEach((fn) => fn());
    };

    if (window.YT && window.YT.Player) {
      pendingInits.forEach((fn) => fn());
    } else if (!document.getElementById("yt-iframe-api")) {
      const tag = document.createElement("script");
      tag.id = "yt-iframe-api";
      tag.src = "https://www.youtube.com/iframe_api";
      document.head.appendChild(tag);
    }
  }
})();
