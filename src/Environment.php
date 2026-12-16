<?php

namespace Multipress;

/**
 * Environment class.
 *
 * @since 1.0.0
 */
class Environment
{
	/**
	 * The database used by this environment.
	 * Set through the constructor.
	 *
	 * @access private
	 *
	 * @since 1.0.0
	 * @var Database
	 */
	private $database = null;

	/**
	 * The hostname of the genesis domain, e.g. `example.org`.
	 * Set through the constructor.
	 *
	 * @access private
	 *
	 * @since 1.0.0
	 * @var string
	 */
	private $genesis_domain;

	/**
	 * Array of string keys and string values for the genesis domain.
	 *
	 * @access private
	 *
	 * @since 1.0.0
	 * @var string[]
	 */
	private $genesis_domain_data = array();

	/**
	 * Array of string keys and string values for the genesis user.
	 *
	 * @access private
	 *
	 * @since 1.0.0
	 * @var string[]
	 */
	private $genesis_user_data = array();

	/**
	 * The current domain being accessed.
	 * This is allowed to be `null` if no domain is being accessed.
	 *
	 * @access private
	 *
	 * @since 1.0.0
	 * @var Domain|null
	 */
	private $current_domain = null;

	/**
	 * The database used to access cookies for an unauthenticated user.
	 * Set through the constructor if needed.
	 *
	 * @access private
	 *
	 * @since 1.2.0
	 * @var Cookie_Database|null
	 */
	private $cookie_database = null;

	/**
	 * The currently authenticated user, or `null` if no user is authenticated.
	 *
	 * @access private
	 *
	 * @since 1.0.0
	 * @var User|null
	 */
	private $current_user = null;

	/**
	 * The document types registered for this environment.
	 *
	 * @access private
	 *
	 * @since 1.0.0
	 * @var Document_Type[]
	 */
	private $types = array();

	/**
	 * The cache of known documents.
	 *
	 * @access private
	 *
	 * @since 1.0.0
	 * @var Document[][][]
	 */
	private $document_cache = array();

	/**
	 * The cache of known domains.
	 *
	 * @access private
	 *
	 * @since 1.0.0
	 * @var Domain[][][]
	 */
	private $domain_cache = array();

	/**
	 * The cache of known users.
	 *
	 * @access private
	 *
	 * @since 1.0.0
	 * @var User[][][]
	 */
	private $user_cache = array();

	/**
	 * Arbitrary data for this environment.
	 * Set through the setter method.
	 *
	 * @access private
	 *
	 * @since 1.1.0
	 * @var array
	 */
	private $data = array();

	/**
	 * Constructor.
	 *
	 * @since 1.0.0
	 *
	 * @param Database $database The database for this environment.
	 * @param string $genesis_domain The hostname of the genesis domain, e.g. `example.org`.
	 * @param array $genesis_domain_data Data for the genesis domain. Optional with an empty array as default.
	 * @param array $genesis_user_data Data for the genesis user. Optional with an empty array as default.
	 */
	public function __construct( Database $database, string $genesis_domain, array $genesis_domain_data = array(), array $genesis_user_data = array() )
	{
		Domain::set_callback_provider( $this );

		$this->database = $database;
		$this->genesis_domain = $genesis_domain;
		$this->genesis_domain_data = $genesis_domain_data;
		$this->genesis_user_data = $genesis_user_data;
		$this->current_domain = Domain::get_by_name( $this, $_SERVER['HTTP_HOST'] );

		$this->determine_current_user();
	}

	/**
	 * Determines the current user for this environment.
	 * Sets an anonymous cookie user if the domain allows user registration.
	 *
	 * @access protected
	 *
	 * @since 1.3.0
	 */
	protected function determine_current_user()
	{
		if ( !isset( $this->cookie_database ) && isset( $this->current_domain ) && $this->current_domain->users_can_register() )
		{
			$this->cookie_database = new Cookie_Database( $this, $_COOKIE );
		}

		if ( isset( $this->cookie_database ) )
		{
			$this->current_user = $this->cookie_database->get_user();
		}
	}

	/**
	 * Sets the current user for this environment.
	 *
	 * If there is a current domain, the user must originate from it.
	 * If not, only the genesis user is accepted.
	 *
	 * @access protected
	 *
	 * @since 1.3.0
	 *
	 * @param User $user The user to set as the current user.
	 *
	 * @return bool Whether the user was successfully set as the current user.
	 */
	final protected function set_current_user( User $user ): bool
	{
		$set = isset( $this->current_domain ) ? $user->id !== 0 && $user->origin->is( $this->current_domain ) : $user->id === 0;

		if ( $set )
		{
			$this->current_user = $user;
		}

		return $set;
	}

	/**
	 * Register a document type with this environment.
	 * It must have a valid slug that does not match an already registered document type.
	 *
	 * @since 1.0.0
	 *
	 * @param Document_Type $type The type to be added.
	 *
	 * @return bool Whether the type was successfully added.
	 */
	public function add_type( Document_Type $type ): bool
	{
		$slug = $type->slug;

		if ( empty( $slug ) || isset( $this->types[ $slug ] ) )
		{
			return false;
		}
		else
		{
			$this->types[ $type->slug ] = $type;
			return true;
		}
	}

	/**
	 * Retrieve a document type registered with this environment having a given slug.
	 *
	 * @since 1.0.0
	 *
	 * @param string $slug The requested slug.
	 *
	 * @return Document_Type|null The type with the requested slug, or `null` if none was found.
	 */
	public function get_type( string $slug )
	{
		return isset( $this->types[ $slug ] ) ? $this->types[ $slug ] : null;
	}

	/**
	 * Private method that saves objects to the caches.
	 *
	 * @access private
	 *
	 * @since 1.0.0
	 *
	 * @param array $cache The cache to save to, passed by reference.
	 * @param string $section The section of the cache to add the object to.
	 * @param string $key Within the section, the key to store the object under.
	 * @param mixed $data The object to be stored.
	 */
	private function save_to_cache( array &$cache, string $section, string $key, $data, $id )
	{
		if ( isset( $cache[ $section ][ $key ] ) )
		{
			$cache[ $section ][ $key ][ $id ] = $data;
		}
		else
		{
			$cache[ $section ][ $key ] = array( $id => $data );
		}
	}

	/**
	 * Private method that retrieves objects from the caches.
	 *
	 * @access private
	 *
	 * @since 1.0.0
	 *
	 * @param array $cache The cache to save to, passed by reference.
	 * @param string $section The section to retrieve the objects from.
	 * @param string $key Within the section, the key to retrieve the objects from.
	 *
	 * @return array Array of objects found.
	 */
	private function get_from_cache( array &$cache, string $section, string $key ): array
	{
		return isset( $cache[ $section ][ $key ] ) ? $cache[ $section ][ $key ] : array();
	}

	/**
	 * Save a document to the document cache.
	 * If the document type is currently being constructed, it will only be saved if `$force` is `true`.
	 *
	 * @since 1.0.0
	 * @since 1.2.2 Added the `$force` parameter.
	 *
	 * @param string $section The section of the cache to add the document to.
	 * @param string $key Within the section, the key to store the document under.
	 * @param Document $data The document to be stored.
	 * @param bool $force Whether to force saving the document in case the document type is currently being constructed. Default false.
	 */
	public function save_to_document_cache( string $section, string $key, Document $data, bool $force = false )
	{
		if ( !Document::constructing( $data->type ) || $force )
		{
			$this->save_to_cache( $this->document_cache, $section, $key, $data, $data->id );
		}
	}

	/**
	 * Retrieve a set of documents from the cache.
	 *
	 * @since 1.0.0
	 *
	 * @param string $section The section to retrieve the documents from.
	 * @param string $key Within the section, the key to retrieve the documents from.
	 *
	 * @return Document[] Array of documents found.
	 */
	public function get_from_document_cache( string $section, string $key )
	{
		return $this->get_from_cache( $this->document_cache, $section, $key );
	}

	/**
	 * Clear all documents from the cache.
	 *
	 * @since 1.2.0
	 */
	public function clear_document_cache()
	{
		$this->document_cache = array();
	}

	/**
	 * Save a domain to the domain cache.
	 *
	 * @since 1.0.0
	 *
	 * @param string $section The section of the cache to add the domain to.
	 * @param string $key Within the section, the key to store the domain under.
	 * @param Domain $data The domain to be stored.
	 */
	public function save_to_domain_cache( string $section, string $key, Domain $data )
	{
		$this->save_to_cache( $this->domain_cache, $section, $key, $data, $data->id );
	}

	/**
	 * Retrieve a set of domains from the cache.
	 *
	 * @since 1.0.0
	 *
	 * @param string $section The section to retrieve the domains from.
	 * @param string $key Within the section, the key to retrieve the domains from.
	 *
	 * @return Domain[] Array of domains found.
	 */
	public function get_from_domain_cache( string $section, string $key )
	{
		return $this->get_from_cache( $this->domain_cache, $section, $key );
	}

	/**
	 * Clear all domains from the cache.
	 *
	 * @since 1.2.0
	 */
	public function clear_domain_cache()
	{
		$this->domain_cache = array();
	}

	/**
	 * Save a user to the user cache.
	 *
	 * @since 1.0.0
	 *
	 * @param string $section The section of the cache to add the user to.
	 * @param string $key Within the section, the key to store the user under.
	 * @param User $data The user to be stored.
	 */
	public function save_to_user_cache( string $section, string $key, User $data )
	{
		$this->save_to_cache( $this->user_cache, $section, $key, $data, $data->id );
	}

	/**
	 * Retrieve a set of users from the cache.
	 *
	 * @since 1.0.0
	 *
	 * @param string $section The section to retrieve the users from.
	 * @param string $key Within the section, the key to retrieve the users from.
	 *
	 * @return User[] Array of users found.
	 */
	public function get_from_user_cache( string $section, string $key )
	{
		return $this->get_from_cache( $this->user_cache, $section, $key );
	}

	/**
	 * Clear all users from the cache.
	 *
	 * @since 1.2.0
	 */
	public function clear_user_cache()
	{
		$this->user_cache = array();
	}

	/**
	 * Getter.
	 *
	 * @since 1.0.0
	 *
	 * @param string $key Key.
	 *
	 * @return mixed Value.
	 */
	final public function __get( $key )
	{
		if ( $key === 'database' )
		{
			return $this->database;
		}

		if ( $key === 'genesis_domain' )
		{
			return $this->genesis_domain;
		}

		if ( $key === 'genesis_domain_data' )
		{
			return $this->genesis_domain_data;
		}

		if ( $key === 'genesis_user_data' )
		{
			return $this->genesis_user_data;
		}

		if ( $key === 'current_domain' )
		{
			return $this->current_domain;
		}

		if ( $key === 'current_user' )
		{
			return $this->current_user;
		}

		if ( $key === 'data' )
		{
			return $this->data;
		}

		return isset( $this->data[ $key ] ) ? $this->data[ $key ] : null;
	}

	/**
	 * Setter.
	 * Used to set arbitrary data.
	 *
	 * @since 1.1.0
	 *
	 * @param string $key Key.
	 * @param mixed $value Value.
	 */
	final public function __set( $key, $value )
	{
		$this->data[ $key ] = $value;
	}

	/**
	 * The callback method for when the environment needs to return a 404 error.
	 * It always calls `exit`, meaning that any code following a call to this method will not get evaluated.
	 *
	 * If a current domain is set, its callback method is used.
	 * If there is no current domain, a default callback is used.
	 *
	 * @since 1.0.0
	 * @since 1.3.0 Now sets the HTTP response code and exits.
	 */
	public function error_404()
	{
		if ( !headers_sent() )
		{
			http_response_code( 404 );
		}

		if ( isset( $this->current_domain ) )
		{
			$this->current_domain->error_404();
		}
		else
		{
			echo 'Error 404';
		}

		exit;
	}

	/**
	 * The callback method for when a domain needs to return a 404 error.
	 *
	 * @since 1.3.0
	 *
	 * @param Domain $domain The domain to check.
	 */
	public function error_404_callback( Domain $domain )
	{
		echo $domain->error_404_default_html();
	}

	/**
	 * The callback method to determine whether new users can register on a given domain.
	 *
	 * @since 1.3.0
	 *
	 * @param Domain $domain The domain to check.
	 *
	 * @return bool Always returns `true`.
	 */
	public function users_can_register_callback( Domain $domain ): bool
	{
		return true;
	}

	/**
	 * The callback method to determine the depth allowed for a given domain and user.
	 *
	 * This method returns the raw value only.
	 * For the effective depth allowed, use `Domain::depth_allowed`.
	 *
	 * @since 1.3.0
	 *
	 * @param Domain $domain The domain to check.
	 * @param User $user The user to check.
	 *
	 * @return int Always returns -1.
	 */
	public function depth_allowed_callback( Domain $domain, User $user ): int
	{
		return -1;
	}

	/**
	 * This method routes the request and echoes the output.
	 * It always calls `exit`, meaning that any code following a call to this method will not get evaluated.
	 *
	 * @since 1.0.0
	 */
	public function route()
	{
		$parts = explode( '/', ltrim( $_SERVER['REQUEST_URI'], '/' ), 2 );

		if ( isset( $parts[0] ) )
		{
			$request = isset( $parts[1] ) ? '/' . $parts[1] : '/';
			$type = $this->get_type( $parts[0] );

			if ( isset( $type ) )
			{
				$type->render( $this, $request );
				exit;
			}
		}

		$this->error_404();
	}
}
