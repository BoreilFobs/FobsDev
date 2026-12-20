<?php

namespace App\Models;

use App\Models\Concerns\HasWork;
use Illuminate\Database\Eloquent\Model;

class Quote extends Model
{
    use HasWork;

    /** Features a visitor can tick on /devis */
    public const FEATURES = ['formulaire_contact' => 'Formulaire de contact', 'galerie_photos' => 'Galerie photos ou portfolio', 'blog' => 'Blog ou actualités', 'reservation_en_ligne' => 'Réservation en ligne', 'espace_client' => 'Espace client ou membre', 'paiement_en_ligne' => 'Paiement en ligne', 'multilingue' => 'Site en plusieurs langues', 'chat_en_ligne' => 'Chat en direct', 'seo_optimisation' => 'Référencement (SEO)', 'integration_reseaux_sociaux' => 'Liens avec les réseaux sociaux'];

    protected $fillable = [
        'full_name',
        'email',
        'phone',
        'company',
        'city',
        'country',
        'project_type',
        'project_description',
        'number_of_pages',
        'features',
        'has_existing_site',
        'existing_site_url',
        'need_content_writing',
        'need_logo_design',
        'need_hosting',
        'budget_range',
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
        'preferred_technologies' => 'array',
        'competitors' => 'array',
        'has_existing_site' => 'boolean',
        'need_content_writing' => 'boolean',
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
        'site_web' => 'Site web',
        'e_commerce' => 'E-commerce',
        'application_web' => 'Application web',
        'application_mobile' => 'Application mobile',
        'refonte' => 'Refonte',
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
