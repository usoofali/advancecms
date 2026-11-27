import axios from 'axios';
window.axios = axios;

window.axios.defaults.headers.common['X-Requested-With'] = 'XMLHttpRequest';

window.axios.interceptors.response.use(
    (response) => response,
    (error) => {
        if (error?.response?.status === 419) {
            const redirectUrl = error.response.data?.redirect
                || document.querySelector('meta[name="login-url"]')?.getAttribute('content')
                || '/login';
            window.location.assign(redirectUrl);
        }

        return Promise.reject(error);
    },
);
