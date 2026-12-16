<?php

// Réglages propres à l'application (à remplir dans .env)
return [
    'frontend_url' => env('FRONTEND_URL', 'http://localhost:5173'),

    // PayGate Global : clé API du tableau de bord marchand. Vide = mode simulation.
    'paygate_key' => env('PAYGATE_API_KEY'),

    // WhatsApp Cloud API (facultatif). Vide = liens wa.me à envoyer d'un clic.
    'whatsapp_token' => env('WHATSAPP_TOKEN'),
    'whatsapp_phone_id' => env('WHATSAPP_PHONE_ID'),
    'whatsapp_modele_relance' => env('WHATSAPP_MODELE_RELANCE', 'relance_abonnement'),
    'whatsapp_modele_resume' => env('WHATSAPP_MODELE_RESUME', 'resume_du_soir'),
];
