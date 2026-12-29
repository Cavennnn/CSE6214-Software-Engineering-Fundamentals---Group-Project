const passwordToggle = document.querySelector("[data-password-toggle]");
const passwordInput = document.querySelector("#auth-password");
const passwordEyeSlash = passwordToggle?.querySelector("[data-eye-slash]");

passwordToggle?.addEventListener("click", () => {
    if (!passwordInput) return;

    const showPassword = passwordInput.type === "password";
    passwordInput.type = showPassword ? "text" : "password";
    passwordToggle.setAttribute("aria-label", showPassword ? "Hide password" : "Show password");
    passwordToggle.setAttribute("aria-pressed", String(showPassword));
    passwordEyeSlash?.toggleAttribute("hidden", showPassword);
});
