import Echo from 'laravel-echo'
import Pusher from 'pusher-js'
import api from '@/utils/api'

window.Pusher = Pusher

const env = window.__ENV__ ?? import.meta.env

const echo = new Echo({
  broadcaster: 'reverb',
  key:      env.VITE_REVERB_APP_KEY,
  wsHost:   env.VITE_REVERB_HOST,
  wsPort:   env.VITE_REVERB_PORT ?? 80,
  wssPort:  env.VITE_REVERB_PORT ?? 443,
  forceTLS: (env.VITE_REVERB_SCHEME ?? 'ws') === 'https',
  enabledTransports: ['ws', 'wss'],
  debug: import.meta.env.DEV,
  // Canaux privés : le Central vérifie les droits avec le jeton du dashboard
  authorizer: (channel) => ({
    authorize: (socketId, callback) => {
      api.post('/broadcasting/auth', { socket_id: socketId, channel_name: channel.name })
        .then(res => callback(null, res.data))
        .catch(error => callback(error))
    },
  }),
})

window.Echo = echo

/** Écoute l'activité des caisses sur ces canaux ; renvoie la fonction d'arrêt. */
export function onActivity(channels, event, callback) {
  const names = [...channels]
  names.forEach(name => echo.private(name).listen(event, callback))
  return () => names.forEach(name => echo.leave(name))
}

export default echo
