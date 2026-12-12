document.addEventListener("click", (event) => {
  const btn = event.target.closest(".hot20-media-facade");
  if (!btn) return;

  const slot = btn.closest(".hot20-media-slot");
  if (!slot) return;

  const provider = slot.dataset.provider;
  const id = slot.dataset.mediaId;
  const title = slot.dataset.title || "Track player";

  const iframe = document.createElement("iframe");
  iframe.dataset.provider = provider;
  iframe.title = title;
  iframe.referrerPolicy = "strict-origin-when-cross-origin";

  if (provider === "youtube") {
    iframe.src = `https://www.youtube-nocookie.com/embed/${encodeURIComponent(id)}?autoplay=1`;
    iframe.allow =
      "accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share";
    iframe.allowFullscreen = true;
  } else if (provider === "spotify") {
    iframe.src = `https://open.spotify.com/embed/track/${encodeURIComponent(id)}?utm_source=generator`;
    iframe.allow = "autoplay; clipboard-write; encrypted-media; fullscreen; picture-in-picture";
  }

  slot.replaceChildren(iframe);
});
