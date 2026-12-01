const passwordField = document.querySelector('#password');
const passwordToggle = document.querySelector('#password-toggle');
const passwordIcon = passwordToggle.querySelector('i');

passwordToggle.addEventListener('click', () => {
    const revealing = passwordField.type === 'password';
    passwordField.type = revealing ? 'text' : 'password';
    const label = revealing ? 'Sembunyikan kata sandi' : 'Tampilkan kata sandi';
    passwordIcon.classList.toggle('fa-eye', !revealing);
    passwordIcon.classList.toggle('fa-eye-slash', revealing);
    passwordToggle.setAttribute('aria-label', label);
    passwordToggle.title = label;
});

passwordField.classList.add('with-toggle');
passwordToggle.hidden = false;
