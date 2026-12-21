<?php

namespace App\Models;

use App\Models\Concerns\HasWork;
use Illuminate\Database\Eloquent\Model;

class Quote extends Model
{
    use HasWork;

    /** Features a visitor can tick on /devis */
    public const FEATURES = ['formulaire_contact' => 'Formulaire de contact', 'galerie_photos' => 'Galerie photos ou portfolio', 'blog' => 'Blog ou actualités', 'reservation_en_ligne' => 'Réservation en ligne', 'espace_client' => 'Espace client ou membre', 'paiement_en_ligne' => 'Paiement en ligne', 'multilingue' => 'Site en plusieurs langues', 'chat_en_ligne' => 'Chat en direct', 'seo_optimisation' => 'Référencement (SEO)', 'integration_reseaux_sociaux' => 'Liens avec les réseaux sociaux'];

    /** The one thing the project must achieve */
    public const GOALS = ['contacts' => 'Recevoir des demandes de clients (appels, WhatsApp, formulaire)', 'vente' => 'Vendre en ligne', 'reservations' => 'Prendre des réservations ou des rendez-vous', 'vitrine' => 'Présenter mon activité et être trouvé sur Google', 'portfolio' => 'Montrer mes réalisations', 'gestion' => 'Gérer mon activité (commandes, stock, clients, équipe)', 'plateforme' => 'Offrir un service en ligne à des utilisateurs', 'autre' => 'Autre, je l’explique dans la description'];

    /** Brackets in FCFA, where the prices are set (a showcase site starts at 100 000, a shop at 250 000) */
    public const BUDGETS = ['moins_100k' => 'Moins de 100 000 FCFA', '100k_250k' => '100 000 à 250 000 FCFA', '250k_500k' => '250 000 à 500 000 FCFA', '500k_1m' => '500 000 à 1 000 000 FCFA', 'plus_1m' => 'Plus de 1 000 000 FCFA', 'conseil' => 'Pas encore fixé, à conseiller'];

    public const PRODUCTS = ['moins_20' => 'Moins de 20', '20_100' => '20 à 100', '100_500' => '100 à 500', 'plus_500' => 'Plus de 500'];

    public const PAYMENTS = ['mobile_money' => 'Mobile Money (Orange Money, MTN MoMo)', 'carte' => 'Carte bancaire', 'livraison' => 'Paiement à la livraison'];

    public const PLATFORMS = ['android' => 'Android', 'ios' => 'iPhone', 'les_deux' => 'Android et iPhone'];

    public const MAINTENANCE = ['client' => 'Le client fera les mises à jour lui-même', 'fobs' => 'Le client veut un suivi mensuel', 'a_voir' => 'Pas encore décidé'];

    /** Answers that only make sense for some project types: the form shows them, and keeps them, only for these */
    public const ONLY_FOR = ['number_of_pages' => ['site_web', 'refonte', 'autre'], 'products' => ['e_commerce'], 'payments' => ['e_commerce'], 'platforms' => ['application_mobile'], 'user_roles' => ['application_web', 'application_mobile'], 'site_issues' => ['refonte']];

    protected $fillable = [
        'full_name',
        'email',
        'phone',
        'company',
        'city',
        'country',
        'activity',
        'project_type',
        'goal',
        'project_description',
        'number_of_pages',
        'features',
        'has_existing_site',
        'existing_site_url',
        'products',
        'payments',
        'platforms',
        'user_roles',
        'site_issues',
        'need_content_writing',
        'need_photos',
        'need_logo_design',
        'need_hosting',
        'maintenance',
        'budget',
        'deadline',
        'design_preferences',
        'color_preferences',
        'reference_sites',
        'preferred_technologies',
        'additional_info',
        'target_audience',
        'competitors',
        'status',
        'admin_notes'
    ];

    protected $casts = [
        'features' => 'array',
        'payments' => 'array',
        'preferred_technologies' => 'array',
        'competitors' => 'array',
        'has_existing_site' => 'boolean',
        'need_content_writing' => 'boolean',
        'need_photos' => 'boolean',
        'need_logo_design' => 'boolean',
        'need_hosting' => 'boolean',
    ];

    public const STATUSES = [
        'nouveau' => 'Nouveau',
        'en_cours' => 'En cours',
        'devis_envoye' => 'Devis envoyé',
        'accepte' => 'Accepté',
        'refuse' => 'Refusé',
        'termine' => 'Terminé',
    ];

    public const STATUS_COLORS = [
        'nouveau' => 'accent',
        'en_cours' => 'secondary',
        'devis_envoye' => 'secondary',
        'accepte' => 'success',
        'refuse' => 'secondary',
        'termine' => 'dark',
    ];

    public const PROJECT_TYPES = [
        'site_web' => 'Site vitrine',
        'e_commerce' => 'Boutique en ligne',
        'application_web' => 'Application web',
        'application_mobile' => 'Application mobile',
        'refonte' => 'Refonte d’un site',
        'autre' => 'Autre',
    ];

    public const DEADLINES = [
        '2_semaines' => '2 semaines',
        '1_mois' => '1 mois',
        '2_mois' => '2 mois',
        '3_mois_plus' => '3 mois ou plus',
        'flexible' => 'Flexible',
    ];

    public function getDeadlineLabelAttribute(): string
    {
        return self::DEADLINES[$this->deadline] ?? str_replace('_', ' ', (string) $this->deadline);
    }

    public function getBudgetLabelAttribute(): string
    {
        return self::BUDGETS[$this->budget] ?? 'Non précisé';
    }

    public function getStatusLabelAttribute(): string
    {
        return self::STATUSES[$this->status] ?? ucfirst(str_replace('_', ' ', (string) $this->status));
    }

    public function getStatusColorAttribute(): string
    {
        return self::STATUS_COLORS[$this->status] ?? 'secondary';
    }

    public function getProjectTypeLabelAttribute(): string
    {
        return self::PROJECT_TYPES[$this->project_type] ?? ucfirst(str_replace('_', ' ', (string) $this->project_type));
    }

    // Scope pour les nouveaux devis
    public function scopeNew($query)
    {
        return $query->where('status', 'nouveau');
    }

    // Scope pour les devis en cours
    public function scopeInProgress($query)
    {
        return $query->where('status', 'en_cours');
    }

    // Scope pour trier par date
    public function scopeLatest($query)
    {
        return $query->orderBy('created_at', 'desc');
    }
}
