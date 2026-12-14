<?php

/**
 * Defines the scopes an OAuth client may request, and which Conduit methods
 * each scope unlocks.
 *
 * OAuth access tokens can only call Conduit methods which are listed in
 * @{method:getMethodScopeMap} (or which explicitly declare
 * `ConduitAPIMethod::SCOPE_ALWAYS`). Every other method is unavailable to
 * OAuth clients, regardless of what the user who authorized the client could
 * do with a session or a Conduit API token.
 */
final class PhabricatorOAuthServerScope extends Phobject {

  const SCOPE_DIFFERENTIAL_READ = 'differential.read';
  const SCOPE_DIFFERENTIAL_WRITE = 'differential.write';

  /**
   * @return array<string, array<string, string>> Map of scope keys to
   *   dictionaries with a human-readable "name" and "description".
   */
  public static function getScopeMap() {
    return array(
      self::SCOPE_DIFFERENTIAL_READ => array(
        'name' => pht('Read Differential Revisions'),
        'description' => pht(
          'Read revisions, diffs, comments and build status that you can '.
          'see.'),
      ),
      self::SCOPE_DIFFERENTIAL_WRITE => array(
        'name' => pht('Update Differential Revisions'),
        'description' => pht(
          'Comment on, review and otherwise update existing revisions on '.
          'your behalf. This does not allow creating new revisions.'),
      ),
    );
  }

  public static function filterScope(array $scope) {
    $valid_scopes = self::getScopeMap();

    foreach ($scope as $key => $scope_item) {
      if (!isset($valid_scopes[$scope_item])) {
        unset($scope[$key]);
      }
    }

    return $scope;
  }

  public static function getScopeName($scope) {
    $spec = idx(self::getScopeMap(), $scope);
    if (!$spec) {
      return $scope;
    }
    return $spec['name'];
  }

  public static function getScopeDescription($scope) {
    $spec = idx(self::getScopeMap(), $scope);
    if (!$spec) {
      return null;
    }
    return $spec['description'];
  }

  /**
   * Map of Conduit method names to the scope required to call them with an
   * OAuth access token. Methods not listed here can not be called by OAuth
   * clients unless they override `ConduitAPIMethod::getRequiredScope()`.
   *
   * @return array<string, string>
   */
  public static function getMethodScopeMap() {
    $read = self::SCOPE_DIFFERENTIAL_READ;
    $write = self::SCOPE_DIFFERENTIAL_WRITE;

    return array(
      // Differential: reading.
      'differential.revision.search' => $read,
      'differential.diff.search' => $read,
      'differential.changeset.search' => $read,
      'differential.getrawdiff' => $read,
      'differential.query' => $read,
      'differential.querydiffs' => $read,

      // Comments and other history. This method can read the transactions of
      // any object type, so it is further restricted to revisions by
      // getRequiredScopeForRequest().
      'transaction.search' => $read,

      // Harbormaster: build status.
      'harbormaster.buildable.search' => $read,
      'harbormaster.build.search' => $read,
      'harbormaster.target.search' => $read,

      // Differential: writing. "differential.revision.edit" can also create
      // revisions, which is prevented by getRequiredScopeForRequest().
      'differential.revision.edit' => $write,
      'differential.createcomment' => $write,
      'differential.createinline' => $write,
    );
  }

  /**
   * @param string $method_name Conduit method name.
   * @return string Required scope, or `ConduitAPIMethod::SCOPE_NEVER`.
   */
  public static function getRequiredScopeForMethod($method_name) {
    return idx(
      self::getMethodScopeMap(),
      $method_name,
      ConduitAPIMethod::SCOPE_NEVER);
  }

  /**
   * Some methods are broader than the scope which grants them, so whether a
   * call is allowed can depend on its parameters as well as the method.
   *
   * @param ConduitAPIMethod $method Method being called.
   * @param ConduitAPIRequest $request Request, including parameters.
   * @return string Required scope, or `ConduitAPIMethod::SCOPE_NEVER`.
   */
  public static function getRequiredScopeForRequest(
    ConduitAPIMethod $method,
    ConduitAPIRequest $request) {

    $scope = $method->getRequiredScope();

    switch ($method->getAPIMethodName()) {
      case 'transaction.search':
        if (!self::isRevisionTransactionSearch($request)) {
          return ConduitAPIMethod::SCOPE_NEVER;
        }
        break;
      case 'differential.revision.edit':
        // Only allow updating existing revisions, not creating new ones.
        $identifier = $request->getValue('objectIdentifier');
        $is_id = is_int($identifier) && ($identifier > 0);
        if (!$is_id && !self::isNonEmptyString($identifier)) {
          return ConduitAPIMethod::SCOPE_NEVER;
        }
        break;
    }

    return $scope;
  }

  private static function isRevisionTransactionSearch(
    ConduitAPIRequest $request) {

    // This runs before Conduit validates parameter types, so values may be of
    // any type. Anything unexpected is treated as not allowed.
    $revision_type = DifferentialRevisionPHIDType::TYPECONST;

    $object_type = $request->getValue('objectType');
    if ($object_type !== null && $object_type !== $revision_type) {
      return false;
    }

    $identifier = $request->getValue('objectIdentifier');
    if ($identifier !== null) {
      if (!self::isNonEmptyString($identifier)) {
        return false;
      }
      if (phid_get_type($identifier) === $revision_type) {
        return true;
      }
      return (bool)preg_match('/^D[1-9]\d*\z/', $identifier);
    }

    // With no identifier, the caller must have asked for revisions by type.
    return ($object_type === $revision_type);
  }

  private static function isNonEmptyString($value) {
    return is_string($value) && strlen($value);
  }

}
