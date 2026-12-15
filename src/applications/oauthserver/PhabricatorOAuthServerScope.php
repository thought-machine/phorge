<?php

/**
 * Defines the scopes an OAuth client may request.
 *
 * Conduit methods declare which scope (if any) they require by overriding
 * `ConduitAPIMethod::getRequiredScope()`. Methods which do not are unavailable
 * to OAuth clients, regardless of what the user who authorized the client
 * could do with a session or a Conduit API token.
 */
final class PhabricatorOAuthServerScope extends Phobject {

  const SCOPE_DIFFERENTIAL_READ = 'differential.read';
  const SCOPE_DIFFERENTIAL_WRITE = 'differential.write';
  const SCOPE_HARBORMASTER_READ = 'harbormaster.read';

  /**
   * @return array<string, array<string, string>> Map of scope keys to
   *   dictionaries with a human-readable "name" and "description".
   */
  public static function getScopeMap() {
    return array(
      self::SCOPE_DIFFERENTIAL_READ => array(
        'name' => pht('Read Differential Revisions'),
        'description' => pht(
          'Read revisions, diffs and comments that you can see.'),
      ),
      self::SCOPE_DIFFERENTIAL_WRITE => array(
        'name' => pht('Update Differential Revisions'),
        'description' => pht(
          'Comment on, review and otherwise update existing revisions on '.
          'your behalf. This does not allow creating new revisions.'),
      ),
      self::SCOPE_HARBORMASTER_READ => array(
        'name' => pht('Read Build Status'),
        'description' => pht(
          'Read the status of builds that you can see, including builds of '.
          'revisions and commits.'),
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

}
