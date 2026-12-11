<?php
/* =========================================================
   « Parler à l'assistant » : l'assistant IA est sur toutes les pages
   publiques (Backend/Fonctions/assistant_ia.php). Cette adresse, utilisée
   par les liens « Accès au chatbot », ouvre simplement la fenêtre :
     - citoyen connecté → son tableau de bord, chat ouvert ;
     - visiteur        → l'accueil, chat ouvert (questions sans compte).
   (?assistant=ouvert est lu par assets/js/click_chatbot.js)
   ========================================================= */
require_once __DIR__ . '/../Backend/Fonctions/gabarit_public.php';
demarrerSessionPublique();

header('Location: ' . (isset($_SESSION['citoyen_id']) ? 'Portail_citoyen.php' : 'index.php') . '?assistant=ouvert');
exit;
