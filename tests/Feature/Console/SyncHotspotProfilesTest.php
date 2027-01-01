<?php

use App\Console\Commands\SyncHotspotProfiles;
use ZillEAli\MikrotikLaravel\Exceptions\ApiException;
use ZillEAli\MikrotikLaravel\Facades\MikroTik;
use ZillEAli\MikrotikLaravel\Services\DiagnosticsManager;
use ZillEAli\MikrotikLaravel\Services\HotspotManager;

const LOGOUT_SCRIPT = ':log info "fin $user"';

beforeEach(fn () => config(['hotspot.on_logout_script' => LOGOUT_SCRIPT]));

/**
 * Routeur simulé : un profil sans script, un avec un autre script, un à jour.
 */
function mockRouterProfiles(): DiagnosticsManager
{
    $hotspot = Mockery::mock(HotspotManager::class);
    $hotspot->shouldReceive('getProfiles')->andReturn([
        ['.id' => '*0', 'name' => 'default'],
        ['.id' => '*1', 'name' => 'portalfy-5M', 'on-logout' => ':log info "ancien"'],
        ['.id' => '*2', 'name' => 'portalfy-10M', 'on-logout' => LOGOUT_SCRIPT],
    ]);

    $diagnostics = Mockery::mock(DiagnosticsManager::class);
    MikroTik::shouldReceive('hotspot')->andReturn($hotspot);
    MikroTik::shouldReceive('diagnostics')->andReturn($diagnostics);

    return $diagnostics;
}

test('the logout script is applied to every profile that does not have it yet', function () {
    $diagnostics = mockRouterProfiles();

    foreach (['*0', '*1'] as $id) {
        $diagnostics->shouldReceive('getRaw')->once()
            ->with('/ip/hotspot/user/profile/set', ['.id' => $id, 'on-logout' => LOGOUT_SCRIPT])
            ->andReturn([]);
    }

    $this->artisan(SyncHotspotProfiles::class)
        ->expectsOutput('default : modifié')
        ->expectsOutput('portalfy-5M : modifié')
        ->expectsOutput('portalfy-10M : déjà à jour')
        ->expectsOutput('2 profil(s) modifié(s) sur 3, 0 échec(s).')
        ->assertSuccessful();
});

test('a dry run shows the old and new scripts without changing the router', function () {
    mockRouterProfiles()->shouldNotReceive('getRaw');

    $this->artisan('hotspot:sync-profiles', ['--dry-run' => true])
        ->expectsOutput('default : serait modifié')
        ->expectsOutput('  avant : (aucun)')
        ->expectsOutput('  après : '.LOGOUT_SCRIPT)
        ->expectsOutput('portalfy-5M : serait modifié')
        ->expectsOutput('  avant : :log info "ancien"')
        ->expectsOutput('  après : '.LOGOUT_SCRIPT)
        ->expectsOutput('portalfy-10M : déjà à jour')
        ->expectsOutput("Simulation : 2 profil(s) à modifier sur 3. Rien n'a été changé.")
        ->assertSuccessful();
});

test('a profile refused by the router does not stop the others but fails the command', function () {
    $diagnostics = mockRouterProfiles();
    $diagnostics->shouldReceive('getRaw')->once()
        ->with(Mockery::any(), Mockery::subset(['.id' => '*0']))
        ->andThrow(new ApiException('refusé'));
    $diagnostics->shouldReceive('getRaw')->once()
        ->with(Mockery::any(), Mockery::subset(['.id' => '*1']))
        ->andReturn([]);

    $this->artisan(SyncHotspotProfiles::class)
        ->expectsOutput('default : échec, refusé')
        ->expectsOutput('portalfy-5M : modifié')
        ->expectsOutput('1 profil(s) modifié(s) sur 3, 1 échec(s).')
        ->assertFailed();
});

test('an unreachable router fails the command', function () {
    $hotspot = Mockery::mock(HotspotManager::class);
    $hotspot->shouldReceive('getProfiles')->andThrow(new ApiException('injoignable'));
    MikroTik::shouldReceive('hotspot')->andReturn($hotspot);

    $this->artisan(SyncHotspotProfiles::class)
        ->expectsOutput('Impossible de lire les profils du routeur : injoignable')
        ->assertFailed();
});

test('without a configured script the router is never contacted', function () {
    config(['hotspot.on_logout_script' => '']);
    MikroTik::shouldReceive('hotspot')->never();

    $this->artisan(SyncHotspotProfiles::class)->assertFailed();
});
