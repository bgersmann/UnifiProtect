<?php

declare(strict_types=1);

require_once __DIR__ . '/../libs/UnifiProtectTile.php';

	class UnifiProtectAlarmProfiles extends IPSModuleStrict
	{
		use UnifiProtectTile;

		private const PARENT_DATAID = '{BBE44630-5AEE-27A0-7D2E-E1D2D776B83B}';
		// Idents der Variablen je Profil im globalen Alarm Manager (Schalter / Status)
		private const PROFILE_ARMED_PREFIX  = 'PA_';
		private const PROFILE_STATUS_PREFIX = 'PS_';

		public function Create():void
		{
			//Never delete this line!
			parent::Create();
			$this->SetVisualizationType(defined('INSTANCE_VISUALIZATION_TYPE_HTML') ? constant('INSTANCE_VISUALIZATION_TYPE_HTML') : 1);
			$this->RegisterPropertyInteger( 'Timer', 0 );
			$this->RegisterPropertyString( 'TileName', '' );
			$this->RegisterAttributeString( 'Profiles', '[]' );
			// Merker der zuletzt erkannten Betriebsart: lokaler Alarm Manager (bis Protect 7.3)
			// oder globaler Alarm Manager (ab Protect 7.4 mit UniFi OS 6.1)
			$this->RegisterAttributeBoolean( 'ExternalAlarmManager', false );
			$this->RegisterTimer( 'Update Data', 0, "UNIFIPAP_getData(\$_IPS['TARGET']);" );
			// Kurzes Nachfassen waehrend Uebergangszustaenden (wird scharf/unscharf geschaltet)
			$this->RegisterTimer( 'Refresh State', 0, "UNIFIPAP_getData(\$_IPS['TARGET']);" );
		}

		public function Destroy():void
		{
			//Never delete this line!
			parent::Destroy();
		}

		public function ApplyChanges():void
		{
			//Never delete this line!
			parent::ApplyChanges();
			$this->SetVisualizationType(defined('INSTANCE_VISUALIZATION_TYPE_HTML') ? constant('INSTANCE_VISUALIZATION_TYPE_HTML') : 1);
			$vpos = 100;

			$profiles = $this->getCachedProfiles();
			// Bedienelemente
			$this->MaintainVariable( 'CurrentProfile', $this->Translate( 'Alarm Profile' ), 3, $this->buildProfilePresentation( $profiles ), $vpos++, true );
			$this->MaintainAction( 'CurrentProfile', true );
			$this->MaintainVariable( 'Armed', $this->Translate( 'Alarm armed' ), 0, $this->buildArmedPresentation(), $vpos++, true );
			$this->MaintainAction( 'Armed', true );

			// Anzeige (ArmMode aus /nvrs)
			$this->MaintainVariable( 'ArmStatus', $this->Translate( 'Arm Status' ), 3, $this->buildArmStatusPresentation(), $vpos++, true );
			$this->MaintainVariable( 'ActiveProfile', $this->Translate( 'Active Profile' ), 3, [ 'PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION, 'ICON' => 'shield-halved' ], $vpos++, true );
			$this->MaintainVariable( 'ArmedAt', $this->Translate( 'Armed At' ), 1, '~UnixTimestamp', $vpos++, true );
			$this->MaintainVariable( 'Breach', $this->Translate( 'Breach detected' ), 0, $this->buildBreachPresentation(), $vpos++, true );

			$TimerMS = $this->ReadPropertyInteger( 'Timer' ) * 1000;
			$this->SetTimerInterval( 'Update Data', $TimerMS );

			if ( $this->HasActiveParent() ) {
				// instance active
				$this->SetStatus( 102 );
				$this->Send( 'getAlarmProfiles', '' );
				$this->getData();
			} else {
				// instance inactive
				$this->SetStatus( 104 );
			}
		}

		public function Send(string $api, string $param1): void
		{
			if ( !$this->HasActiveParent() ) {
				$this->SendDebug( 'UnifiPAlarmProfiles', 'No active parent (Gateway) configured.', 0 );
				return;
			}
			$data = $this->SendDataToParent( json_encode( [ 'DataID' => self::PARENT_DATAID,
				'Api'        => $api,
				'InstanceID' => $this->InstanceID,
				'Param1'     => $param1,
				'ID'         => ''
				] ) );
			if ( $data === false ) {
				$this->SendDebug( 'UnifiPAlarmProfiles', 'Send Data error: ' . $api, 0 );
				return;
			}
			switch ( $api ) {
				case 'getAlarmProfiles':
					$profiles = unserialize( $data );
					if ( !is_array( $profiles ) ) {
						$profiles = [];
					}
					$this->SendDebug( 'UnifiPAlarmProfiles', 'Profiles: ' . json_encode( $profiles ), 0 );
					$this->applyProfiles( $profiles, true );
					break;
				default:
					break;
			}
		}

		// Uebernimmt die Profil-Liste in Cache, Auswahl-Variable, Formular und Kachel.
		// Ohne $force nur, wenn sich IDs oder Namen geaendert haben (spart Arbeit beim Polling).
		private function applyProfiles(array $profiles, bool $force = false): void
		{
			$reduced = array();
			foreach ( $profiles as $profile ) {
				if ( is_array( $profile ) && isset( $profile['id'] ) ) {
					$reduced[] = [ 'id' => (string)$profile['id'], 'name' => (string)( $profile['name'] ?? $profile['id'] ) ];
				}
			}
			$encoded = json_encode( $reduced );
			if ( !$force && $encoded === $this->ReadAttributeString( 'Profiles' ) ) {
				return;
			}
			$this->WriteAttributeString( 'Profiles', $encoded );
			// Auswahl-Variable an die aktuelle Profil-Liste anpassen
			$this->MaintainVariable( 'CurrentProfile', $this->Translate( 'Alarm Profile' ), 3, $this->buildProfilePresentation( $reduced ), 100, true );
			$this->MaintainAction( 'CurrentProfile', true );
			// Konfigurations-Formular aktualisieren
			$this->UpdateFormField( 'ProfileList', 'values', json_encode( $this->buildProfileListValues( $reduced ) ) );
			// Kachel: Profil-Auswahl aktualisieren
			$this->TileUpdate( [ 'profiles' => $reduced ] );
		}

		public function getProfiles(): void
		{
			$this->Send( 'getAlarmProfiles', '' );
		}

		public function getData(): void
		{
			if ( !$this->HasActiveParent() ) {
				return;
			}
			$state = $this->fetchAlarmState();
			if ( empty( $state ) ) {
				$this->SendDebug( 'UnifiPAlarmProfiles', 'No alarm state received.', 0 );
				return;
			}
			$this->updateAlarmState( $state );
		}

		public function RequestAction($Ident, $Value): void
		{
			switch ( $Ident ) {
				case 'CurrentProfile':
					$profileID = (string)$Value;
					$this->SendDebug( 'UnifiPAlarmProfiles', 'Set current arm profile: ' . $profileID, 0 );
					// Lokaler Alarm Manager: Profil am Controller setzen. Globaler Alarm Manager:
					// die Auswahl ist nur die Vorgabe, welches Profil beim Scharfschalten genutzt wird.
					if ( $profileID !== '' && !$this->ReadAttributeBoolean( 'ExternalAlarmManager' ) ) {
						$this->Send( 'setCurrentArmProfile', $profileID );
					}
					$this->SetValue( $Ident, $profileID );
					$this->TileUpdate( [ 'currentProfile' => $profileID ] );
					break;
				case 'Armed':
					$state = $this->fetchAlarmState();
					if ( empty( $state ) ) {
						$this->SendDebug( 'UnifiPAlarmProfiles', 'No alarm state received, cannot switch.', 0 );
						return;
					}
					$external = (bool)( $state['external'] ?? false );
					$status   = (string)( $state['status'] ?? '' );
					if ( $Value ) {
						// Scharfschalten nur aus dem unscharfen Zustand heraus
						if ( $status !== 'disabled' ) {
							$this->SendDebug( 'UnifiPAlarmProfiles', 'Cannot arm, current status: ' . $status, 0 );
							$this->LogMessage( $this->Translate( 'Alarm can only be armed when the current status is "disabled".' ) . ' (' . $status . ')', KL_WARNING );
							$this->updateAlarmState( $state ); // Schalter auf echten Zustand zuruecksetzen
							return;
						}
						$profileID = (string)$this->GetValue( 'CurrentProfile' );
						if ( $external ) {
							// Nur ein Profil scharf schalten, das es am Controller wirklich gibt -
							// eine veraltete Auswahl darf nicht zu einem anderen Profil fuehren
							$profileID = $this->resolveArmableProfile( $profileID, $state['profiles'] ?? array() );
							if ( $profileID === '' ) {
								$this->LogMessage( $this->Translate( 'Please select an alarm profile before arming.' ), KL_WARNING );
								$this->updateAlarmState( $state );
								return;
							}
							$this->SetValue( 'CurrentProfile', $profileID );
							$this->SendDebug( 'UnifiPAlarmProfiles', 'Arm external profile: ' . $profileID, 0 );
							$this->Send( 'armExternalProfile', $profileID );
						} else {
							// Gewaehltes Profil sicherstellen, dann scharf schalten
							if ( $profileID !== '' ) {
								$this->Send( 'setCurrentArmProfile', $profileID );
							}
							$this->SendDebug( 'UnifiPAlarmProfiles', 'Enable arm alarm', 0 );
							$this->Send( 'enableArmAlarm', '' );
						}
					} else {
						if ( $external ) {
							// Alle nicht-unscharfen Profile unscharf schalten
							$this->SendDebug( 'UnifiPAlarmProfiles', 'Disarm external profiles', 0 );
							$this->Send( 'disarmExternalProfile', '' );
						} else {
							$this->SendDebug( 'UnifiPAlarmProfiles', 'Disable arm alarm', 0 );
							$this->Send( 'disableArmAlarm', '' );
						}
					}
					// Echten Zustand nachladen
					$this->getData();
					break;
				default:
					// Schalter eines einzelnen Profils (globaler Alarm Manager)
					if ( strpos( (string)$Ident, self::PROFILE_ARMED_PREFIX ) === 0 ) {
						$this->switchProfile( (string)$Ident, (bool)$Value );
						break;
					}
					throw new Exception( 'Invalid Ident' );
			}
		}

		// Schaltet genau ein Profil des globalen Alarm Managers scharf bzw. unscharf
		private function switchProfile(string $ident, bool $arm): void
		{
			$profileID = '';
			foreach ( $this->getCachedProfiles() as $profile ) {
				if ( is_array( $profile ) && self::PROFILE_ARMED_PREFIX . $this->profileSlug( (string)( $profile['id'] ?? '' ) ) === $ident ) {
					$profileID = (string)$profile['id'];
					break;
				}
			}
			if ( $profileID === '' ) {
				$this->SendDebug( 'UnifiPAlarmProfiles', 'Unknown profile variable: ' . $ident, 0 );
				return;
			}
			$this->SendDebug( 'UnifiPAlarmProfiles', ( $arm ? 'Arm' : 'Disarm' ) . ' external profile: ' . $profileID, 0 );
			$this->Send( $arm ? 'armExternalProfile' : 'disarmExternalProfile', $profileID );
			// Echten Zustand nachladen
			$this->getData();
		}

		// Ident-tauglicher Teil einer Profil-ID (nur Buchstaben und Ziffern)
		private function profileSlug(string $profileID): string
		{
			return (string)preg_replace( '/[^a-zA-Z0-9]/', '', $profileID );
		}

		/**
		 * Globaler Alarm Manager: dort haengt der Zustand am einzelnen Profil und mehrere Profile
		 * koennen gleichzeitig scharf sein. Je Profil werden ein Schalter und ein Status gepflegt;
		 * verwaiste Profil-Variablen (Profil geloescht oder lokaler Modus) werden entfernt.
		 * Liefert die Profil-Zustaende fuer die Kachel.
		 */
		private function syncProfileVariables(array $profiles, bool $external): array
		{
			$expected = array();
			$tile     = array();
			$pos      = 200;
			if ( $external ) {
				foreach ( $profiles as $profile ) {
					if ( !is_array( $profile ) || !isset( $profile['id'] ) ) {
						continue;
					}
					$slug = $this->profileSlug( (string)$profile['id'] );
					if ( $slug === '' ) {
						continue;
					}
					$name        = (string)( $profile['name'] ?? $profile['id'] );
					$armedIdent  = self::PROFILE_ARMED_PREFIX . $slug;
					$statusIdent = self::PROFILE_STATUS_PREFIX . $slug;
					$expected[ $armedIdent ]  = true;
					$expected[ $statusIdent ] = true;
					// Nur anlegen, wenn die Variable fehlt - Name und Position gehoeren danach dem Nutzer
					if ( @$this->GetIDForIdent( $armedIdent ) === false ) {
						$this->MaintainVariable( $armedIdent, $name . ' - ' . $this->Translate( 'Alarm armed' ), 0, $this->buildArmedPresentation(), $pos, true );
						$this->MaintainAction( $armedIdent, true );
					}
					if ( @$this->GetIDForIdent( $statusIdent ) === false ) {
						$this->MaintainVariable( $statusIdent, $name . ' - ' . $this->Translate( 'Arm Status' ), 3, $this->buildArmStatusPresentation(), $pos + 1, true );
					}
					$pos += 2;

					$stateMap = [ 'breached' => 'breach', 'breaching' => 'breach', 'armed' => 'armed', 'arming' => 'arming' ];
					$status   = $stateMap[ (string)( $profile['state'] ?? '' ) ] ?? 'disabled';
					$armed    = $status !== 'disabled';
					$this->SetValue( $armedIdent, $armed );
					$this->SetValue( $statusIdent, $status );
					$tile[] = [ 'id' => (string)$profile['id'], 'ident' => $armedIdent, 'name' => $name, 'status' => $status, 'armed' => $armed ];
				}
			}
			foreach ( IPS_GetChildrenIDs( $this->InstanceID ) as $childID ) {
				$object = IPS_GetObject( $childID );
				if ( ( $object['ObjectType'] ?? 0 ) !== 2 ) {
					continue;
				}
				$ident = (string)( $object['ObjectIdent'] ?? '' );
				$isProfileVariable = strpos( $ident, self::PROFILE_ARMED_PREFIX ) === 0 || strpos( $ident, self::PROFILE_STATUS_PREFIX ) === 0;
				if ( $isProfileVariable && !isset( $expected[ $ident ] ) ) {
					$this->UnregisterVariable( $ident );
				}
			}
			return $tile;
		}

		// Liefert die ID des scharfzuschaltenden Profils: die Auswahl, wenn sie am Controller
		// existiert; sonst das einzige vorhandene Profil; sonst leer (keine Vermutung).
		private function resolveArmableProfile(string $selectedID, array $profiles): string
		{
			$ids = array();
			foreach ( $profiles as $profile ) {
				if ( is_array( $profile ) && isset( $profile['id'] ) ) {
					$ids[] = (string)$profile['id'];
				}
			}
			if ( $selectedID !== '' && in_array( $selectedID, $ids, true ) ) {
				return $selectedID;
			}
			return count( $ids ) === 1 ? $ids[0] : '';
		}

		public function GetConfigurationForm():string
		{
			if ( $this->HasActiveParent() ) {
				$this->Send( 'getAlarmProfiles', '' );
				$this->getData();
			}

			$arrayStatus = array();
			$arrayStatus[] = array( 'code' => 102, 'icon' => 'active', 'caption' => $this->Translate( 'Instance is active' ) );
			$arrayStatus[] = array( 'code' => 104, 'icon' => 'inactive', 'caption' => $this->Translate( 'Instance is inactive' ) );

			$arrayElements = array();
			$arrayElements[] = array( 'type' => 'Label', 'bold' => true, 'label' => $this->Translate( 'UniFi Protect Alarm Profiles' ) );
			$arrayElements[] = array( 'type' => 'Label', 'label' => $this->Translate( 'Supports the local alarm manager and the global alarm manager (Protect 7.4 and newer). The mode is detected automatically.' ) );
			$arrayElements[] = array( 'type' => 'Label', 'label' => $this->Translate( 'Detected mode: ' ) . $this->Translate( $this->ReadAttributeBoolean( 'ExternalAlarmManager' ) ? 'Global alarm manager' : 'Local alarm manager' ) );
			$arrayElements[] = array( 'type' => 'NumberSpinner', 'name' => 'Timer', 'caption' => $this->Translate( 'Update interval (s) -> 0=Off' ) );
			$arrayElements[] = array( 'type' => 'ValidationTextBox', 'name' => 'TileName', 'caption' => $this->Translate( 'Tile display name (optional)' ) );

			$arrayElements[] = array( 'type' => 'Label', 'bold' => true, 'label' => $this->Translate( 'Available Alarm Profiles' ) );
			$arrayElements[] = array(
				'type'                         => 'List',
				'name'                         => 'ProfileList',
				'rowCount'                     => 6,
				'add'                          => false,
				'delete'                       => false,
				'loadValuesFromConfiguration'  => false,
				'columns'                      => array(
					array( 'caption' => $this->Translate( 'Name' ), 'name' => 'Name', 'width' => 'auto' ),
					array( 'caption' => $this->Translate( 'ID' ), 'name' => 'ID', 'width' => '250px' )
				),
				'values'                       => $this->buildProfileListValues( $this->getCachedProfiles() )
			);

			$arrayActions = array();
			$arrayActions[] = array(
				'type'  => 'RowLayout',
				'items' => array(
					array( 'type' => 'Button', 'label' => $this->Translate( 'Read Profiles' ), 'onClick' => 'UNIFIPAP_getProfiles($id);' ),
					array( 'type' => 'Button', 'label' => $this->Translate( 'Update Status' ), 'onClick' => 'UNIFIPAP_getData($id);' )
				)
			);

			return JSON_encode( array( 'status' => $arrayStatus, 'elements' => $arrayElements, 'actions' => $arrayActions ) );
		}

		// Holt den Alarm-Zustand vom Gateway - einheitlich fuer lokalen und globalen Alarm Manager
		private function fetchAlarmState(): array
		{
			if ( !$this->HasActiveParent() ) {
				return array();
			}
			$data = $this->SendDataToParent( json_encode( [ 'DataID' => self::PARENT_DATAID,
				'Api'        => 'getAlarmState',
				'InstanceID' => $this->InstanceID,
				'Param1'     => '',
				'ID'         => ''
				] ) );
			if ( $data === false ) {
				return array();
			}
			$state = unserialize( $data );
			return is_array( $state ) ? $state : array();
		}

		private function updateAlarmState(array $state): void
		{
			$external = (bool)( $state['external'] ?? false );
			if ( $external !== $this->ReadAttributeBoolean( 'ExternalAlarmManager' ) ) {
				$this->WriteAttributeBoolean( 'ExternalAlarmManager', $external );
			}
			$profiles = ( isset( $state['profiles'] ) && is_array( $state['profiles'] ) ) ? $state['profiles'] : array();
			if ( isset( $state['profiles'] ) && is_array( $state['profiles'] ) ) {
				$this->applyProfiles( $profiles );
			}
			// Im globalen Modus je Profil Schalter + Status pflegen (im lokalen Modus aufraeumen)
			$profileStates = $this->syncProfileVariables( $profiles, $external );

			$status    = (string)( $state['status'] ?? '' );
			$profileID = (string)( $state['activeProfileId'] ?? '' );
			$armedAt   = (int)( $state['armedAt'] ?? 0 );
			$breach    = (bool)( $state['breach'] ?? false );
			$armed     = $status !== '' && $status !== 'disabled';

			$this->SetValue( 'ArmStatus', $status );
			$this->SetValue( 'ActiveProfile', $this->resolveProfileName( $profileID ) );
			$this->SetValue( 'ArmedAt', $armedAt );
			$this->SetValue( 'Breach', $breach );
			// Schalter "Alarm armed" auf echten Zustand spiegeln (alles ausser "disabled" gilt als scharf)
			$this->SetValue( 'Armed', $armed );

			// Aktives Profil in der Auswahl anzeigen. Im globalen Modus gibt es unscharf kein
			// aktives Profil - dann bleibt die Auswahl des Nutzers stehen.
			if ( $profileID !== '' ) {
				$this->SetValue( 'CurrentProfile', $profileID );
			}
			$selectedID = (string)$this->GetValue( 'CurrentProfile' );

			$summary = $status;
			if ( $profileID !== '' ) {
				$summary .= ' - ' . $this->resolveProfileName( $profileID );
			}
			if ( $summary !== '' ) {
				$this->SetSummary( $summary );
			}

			// Kachel (HTML-SDK) mit dem aktuellen Alarm-Zustand aktualisieren
			$this->TileUpdate( [
				'name'           => $this->TileDisplayName(),
				'status'         => $status,
				'profile'        => $this->resolveProfileName( $profileID !== '' ? $profileID : $selectedID ),
				'currentProfile' => $selectedID,
				'armedAt'        => $armedAt,
				'breach'         => $breach,
				'armed'          => $armed,
				'external'       => $external,
				'profileStates'  => $profileStates
			] );

			// Waehrend des Scharf-/Unscharfschaltens kurz nachfassen, damit der Endzustand
			// auch ohne eingestelltes Abfrageintervall ankommt
			// (gilt auch, wenn nur ein einzelnes Profil gerade scharf geschaltet wird)
			$transitional = in_array( $status, [ 'arming', 'disarming' ], true ) || in_array( 'arming', array_column( $profileStates, 'status' ), true );
			$this->SetTimerInterval( 'Refresh State', $transitional ? 5000 : 0 );
		}

		private function TileKind(): string
		{
			return 'alarm';
		}

		private function TileRefresh(): void
		{
			if ( !$this->HasActiveParent() ) {
				return;
			}
			$this->Send( 'getAlarmProfiles', '' );
			$this->getData();
		}

		private function resolveProfileName(string $profileID): string
		{
			if ( $profileID === '' ) {
				return '';
			}
			foreach ( $this->getCachedProfiles() as $profile ) {
				if ( is_array( $profile ) && (string)( $profile['id'] ?? '' ) === $profileID ) {
					return (string)( $profile['name'] ?? $profileID );
				}
			}
			return $profileID;
		}

		private function getCachedProfiles(): array
		{
			$profiles = json_decode( $this->ReadAttributeString( 'Profiles' ), true );
			if ( !is_array( $profiles ) ) {
				return array();
			}
			return $profiles;
		}

		private function buildProfileListValues(array $profiles): array
		{
			$values = array();
			foreach ( $profiles as $profile ) {
				if ( !is_array( $profile ) ) {
					continue;
				}
				$values[] = array(
					'Name' => (string)( $profile['name'] ?? '' ),
					'ID'   => (string)( $profile['id'] ?? '' )
				);
			}
			return $values;
		}

		private function buildProfilePresentation(array $profiles): array
		{
			$options = array();
			foreach ( $profiles as $profile ) {
				if ( !is_array( $profile ) || !isset( $profile['id'] ) ) {
					continue;
				}
				$options[] = array(
					'Caption'     => (string)( $profile['name'] ?? $profile['id'] ),
					'Value'       => (string)$profile['id'],
					'IconValue'   => '',
					'IconActive'  => false
				);
			}
			if ( empty( $options ) ) {
				$options[] = array(
					'Caption'     => $this->Translate( 'No profiles found' ),
					'Value'       => '',
					'IconValue'   => '',
					'IconActive'  => false
				);
			}
			return array(
				'PRESENTATION' => VARIABLE_PRESENTATION_ENUMERATION,
				'ICON'         => 'shield-halved',
				'OPTIONS'      => json_encode( $options )
			);
		}

		private function buildArmedPresentation(): array
		{
			return array(
				'PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION,
				'ICON'         => 'shield',
				'OPTIONS'      => json_encode( array(
					array( 'Value' => false, 'Caption' => $this->Translate( 'Disarmed' ), 'IconValue' => 'shield', 'IconActive' => true, 'ColorActive' => true, 'ColorValue' => 16077123 ),
					array( 'Value' => true, 'Caption' => $this->Translate( 'Armed' ), 'IconValue' => 'shield-check', 'IconActive' => true, 'ColorActive' => true, 'ColorValue' => 1692672 )
				) )
			);
		}

		private function buildArmStatusPresentation(): array
		{
			return array(
				'PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION,
				'ICON'         => 'shield',
				'OPTIONS'      => json_encode( array(
					array( 'Value' => 'disabled',  'Caption' => $this->Translate( 'Disabled' ),  'IconValue' => 'shield',       'IconActive' => true, 'ColorActive' => true, 'ColorValue' => 8421504 ),
					array( 'Value' => 'arming',    'Caption' => $this->Translate( 'Arming' ),    'IconValue' => 'shield-halved','IconActive' => true, 'ColorActive' => true, 'ColorValue' => 16766720 ),
					array( 'Value' => 'armed',     'Caption' => $this->Translate( 'Armed' ),     'IconValue' => 'shield-check', 'IconActive' => true, 'ColorActive' => true, 'ColorValue' => 1692672 ),
					array( 'Value' => 'disarming', 'Caption' => $this->Translate( 'Disarming' ), 'IconValue' => 'shield-halved','IconActive' => true, 'ColorActive' => true, 'ColorValue' => 16766720 ),
					array( 'Value' => 'breach',    'Caption' => $this->Translate( 'Breach' ),    'IconValue' => 'shield-xmark', 'IconActive' => true, 'ColorActive' => true, 'ColorValue' => 16711680 )
				) )
			);
		}

		private function buildBreachPresentation(): array
		{
			return array(
				'PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION,
				'ICON'         => 'triangle-exclamation',
				'OPTIONS'      => json_encode( array(
					array( 'Value' => false, 'Caption' => $this->Translate( 'No breach' ), 'IconValue' => 'shield-check', 'IconActive' => true, 'ColorActive' => true, 'ColorValue' => 1692672 ),
					array( 'Value' => true,  'Caption' => $this->Translate( 'Breach' ),    'IconValue' => 'triangle-exclamation', 'IconActive' => true, 'ColorActive' => true, 'ColorValue' => 16711680 )
				) )
			);
		}
	}
