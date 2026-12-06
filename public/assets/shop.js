"use strict";

document.addEventListener("click", (event) => {
    const dialogButton = event.target.closest("[data-dialog]");
    if (dialogButton) {
        const dialog = document.getElementById(dialogButton.dataset.dialog);
        if (dialog && !dialog.open) {
            dialog.showModal();
            dialog.querySelector('input[type="search"]')?.focus();
        }
    }
    const galleryButton = event.target.closest("[data-gallery-image]");
    if (galleryButton) {
        const gallery = galleryButton.closest(".product-gallery");
        const photo = gallery.querySelector("[data-gallery-main]");
        photo.src = galleryButton.dataset.galleryImage;
        photo.alt = galleryButton.dataset.galleryAlt;
        gallery.querySelectorAll("[data-gallery-image]").forEach((button) => {
            button.setAttribute("aria-pressed", String(button === galleryButton));
        });
    }
    const confirmButton = event.target.closest("[data-confirm]");
    if (confirmButton && !window.confirm(confirmButton.dataset.confirm)) {
        event.preventDefault();
    }
});

document.querySelectorAll(".shop-dialog").forEach((dialog) => {
    dialog.addEventListener("click", (event) => {
        const bounds = dialog.getBoundingClientRect();
        if (event.target === dialog && (event.clientX < bounds.left || event.clientX > bounds.right ||
            event.clientY < bounds.top || event.clientY > bounds.bottom)) {
            dialog.close();
        }
    });
});

const filters = document.querySelector("details.filters");
if (filters && matchMedia("(max-width: 660px)").matches) {
    filters.open = false;
}

const variants = document.querySelector("[data-variant-form]");
if (variants) {
    variants.addEventListener("change", (event) => {
        if (event.target.name === "variant_id") {
            const { size, color, available } = event.target.dataset;
            variants.querySelector("[data-size-stock]").textContent = `EU ${size} · ${color} — в наличии ${available} шт.`;
        }
    });
}

const carousel = document.querySelector("[data-carousel]");
if (carousel) {
    const slides = Array.from(carousel.querySelectorAll("[data-slide]"));
    const copy = Array.from(carousel.querySelectorAll("[data-slide-copy]"));
    const duration = 5500;
    let index = 0;
    let timer;
    let pageActive = true;

    const showSlide = () => {
        slides.forEach((image, position) => {
            const active = position === index;
            image.hidden = !active;
            image.toggleAttribute("data-slide-current", active);
            copy[position]?.toggleAttribute("hidden", !active);
            copy[position]?.toggleAttribute("data-slide-current", active);
        });
    };

    const scheduleRotation = () => {
        window.clearTimeout(timer);
        const playing = slides.length > 1 && pageActive && !document.hidden;
        if (playing) {
            timer = window.setTimeout(() => {
                index = (index + 1) % slides.length;
                showSlide();
                scheduleRotation();
            }, duration);
        }
    };

    showSlide();
    scheduleRotation();
    document.addEventListener("visibilitychange", scheduleRotation);
    window.addEventListener("pagehide", () => {
        pageActive = false;
        scheduleRotation();
    });
    window.addEventListener("pageshow", () => {
        pageActive = true;
        scheduleRotation();
    });
}

const checkout = document.querySelector("[data-checkout]");
if (checkout) {
    const promo = checkout.elements.promo_code;
    const promoButton = checkout.querySelector("[data-promo]");
    const promoMessage = checkout.querySelector("[data-promo-message]");
    let quoteRequest;

    const updateReceiving = () => {
        const method = checkout.elements.delivery_method.value;
        checkout.querySelectorAll("[data-method]").forEach((field) => {
            const selected = field.dataset.method === method;
            field.hidden = !selected;
            const input = field.querySelector("input,select");
            input.required = selected;
            input.disabled = !selected;
        });
    };

    const refreshQuote = async () => {
        quoteRequest?.abort();
        const request = new AbortController();
        quoteRequest = request;
        const body = new URLSearchParams({
            action: "quote",
            _csrf: checkout.elements._csrf.value,
            delivery_method: checkout.elements.delivery_method.value,
            promo_code: promo.value.trim(),
        });
        promoButton.setAttribute("aria-busy", "true");
        try {
            const response = await fetch(location.pathname + location.search, {
                method: "POST",
                body,
                signal: request.signal,
                headers: { Accept: "application/json" },
            });
            if (!response.ok) throw new Error("Quote unavailable");
            const result = await response.json();
            for (const name of ["subtotal", "discount", "delivery", "total"]) {
                const prefix = name === "discount" && !result.discount.startsWith("0") ? "−" : "";
                checkout.querySelector('[data-quote="' + name + '"]').textContent = prefix + result[name];
            }
            promoMessage.textContent = result.message;
            promoMessage.classList.toggle("form-error", !result.valid);
        } catch (error) {
            if (error.name !== "AbortError") {
                promoMessage.textContent = "Не удалось обновить сумму. Повторите попытку.";
                promoMessage.classList.add("form-error");
            }
        } finally {
            if (request === quoteRequest) promoButton.removeAttribute("aria-busy");
        }
    };

    updateReceiving();
    checkout.addEventListener("change", (event) => {
        if (event.target.name === "delivery_method") {
            updateReceiving();
            void refreshQuote();
        }
        if (event.target === promo) void refreshQuote();
    });
    promoButton.addEventListener("click", () => void refreshQuote());
    promo.addEventListener("keydown", (event) => {
        if (event.key === "Enter") {
            event.preventDefault();
            void refreshQuote();
        }
    });
    checkout.addEventListener("submit", () => {
        checkout.querySelector(".checkout-submit").disabled = true;
    });
    window.addEventListener("pageshow", () => {
        checkout.querySelector(".checkout-submit").disabled = false;
    });
}
