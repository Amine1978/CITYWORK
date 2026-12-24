<?php

namespace App\Livewire\Forms;

use App\Models\Client;
use Illuminate\Validation\Rule;
use Livewire\Form;

/**
 * Identité et coordonnées d'un client.
 */
class ClientForm extends Form
{
    public ?int $clientId = null;

    public string $raison_sociale = '';

    public string $contact = '';

    public string $identifiant_fiscal = '';

    public string $personne = 'morale';

    public string $compte_comptable = '';

    public string $adresse = '';

    public string $telephone = '';

    public string $email = '';

    public string $notes = '';

    public function edit(Client $client): void
    {
        $this->clientId = $client->id;
        foreach (['raison_sociale', 'contact', 'identifiant_fiscal', 'personne', 'compte_comptable', 'adresse', 'telephone', 'email', 'notes'] as $field) {
            $this->{$field} = (string) $client->{$field};
        }
        $this->resetErrorBag();
    }

    public function blank(string $compteSuggere = ''): void
    {
        $this->reset();
        $this->compte_comptable = $compteSuggere;
        $this->resetErrorBag();
    }

    /**
     * @return array<string, string|null>
     */
    public function payload(): array
    {
        $clean = fn (string $v) => filled($v) ? trim($v) : null;

        return [
            'raison_sociale' => trim($this->raison_sociale),
            'contact' => $clean($this->contact),
            'identifiant_fiscal' => $clean($this->identifiant_fiscal),
            'personne' => $this->personne === Client::PHYSIQUE ? Client::PHYSIQUE : Client::MORALE,
            'compte_comptable' => trim($this->compte_comptable),
            'adresse' => $clean($this->adresse),
            'telephone' => $clean($this->telephone),
            'email' => filled($this->email) ? mb_strtolower(trim($this->email)) : null,
            'notes' => $clean($this->notes),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(): array
    {
        return [
            'raison_sociale' => ['required', 'string', 'max:160'],
            'contact' => ['nullable', 'string', 'max:120'],
            'identifiant_fiscal' => ['nullable', 'string', 'max:40'],
            'personne' => ['required', Rule::in([Client::MORALE, Client::PHYSIQUE])],
            // Vide à la création = prochain numéro libre de la série 411.
            'compte_comptable' => [$this->clientId ? 'required' : 'nullable', 'regex:/^\d{3,12}$/', Rule::unique('clients', 'compte_comptable')->ignore($this->clientId)],
            'adresse' => ['nullable', 'string', 'max:255'],
            'telephone' => ['nullable', 'string', 'max:40', 'regex:/^[0-9+().\s-]{6,40}$/'],
            'email' => ['nullable', 'email', 'max:190'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function messages(): array
    {
        return [
            'compte_comptable.regex' => __('clients.errors.compte_format'),
            'compte_comptable.unique' => __('clients.errors.compte_unique'),
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function validationAttributes(): array
    {
        return __('clients.fields');
    }
}
