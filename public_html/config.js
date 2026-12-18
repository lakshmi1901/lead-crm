// Lead CRM frontend settings. Plain file: edit it on the server, no rebuild needed.
//
// Default below matches the delivered layout: the backend folder sits inside this folder as "backend".
//   site root/            index.html, config.js, assets/   <- frontend
//   site root/backend/    api/, uploads/, install/         <- backend
//
// Other setups:
//   apiBase: ''                               backend files in THIS folder (api/ and uploads/ beside index.html)
//   apiBase: '/crm-api/api'                   backend in another folder on the same site
//   apiBase: 'https://api.example.com/api'    backend on its own domain or subdomain
//       -> for a different domain, also set APP_ALLOWED_ORIGINS in the backend's api/config/.env
// filesBase is worked out from apiBase; set it only when uploads/ is somewhere unusual.
window.LEAD_CRM = {
  apiBase: './backend/api',
  filesBase: '',
};
